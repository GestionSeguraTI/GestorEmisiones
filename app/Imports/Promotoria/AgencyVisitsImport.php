<?php

namespace App\Imports\Promotoria;

use App\Imports\Concerns\ParsesExcelDates;
use App\Models\AgencyVisit;
use App\Models\General\Agency;
use App\Models\General\Executive;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class AgencyVisitsImport implements SkipsUnknownSheets, WithMultipleSheets
{
    private AgencyVisitsScheduleSheetImport $sheetImport;

    public function __construct(?int $actorUserId = null)
    {
        $this->sheetImport = new AgencyVisitsScheduleSheetImport($actorUserId);
    }

    public function sheets(): array
    {
        // Solo procesa la primera hoja (Programacion), ignorando catalogos Agencias y Ejecutivos
        return [
            0 => $this->sheetImport,
        ];
    }

    public function onUnknownSheet($sheetName): void
    {
        // Hojas adicionales de referencia (Agencias, Ejecutivos) se omiten intencionalmente.
    }

    public function summary(): array
    {
        return $this->sheetImport->summary();
    }
}

class AgencyVisitsScheduleSheetImport implements ToCollection, WithHeadingRow
{
    use ParsesExcelDates;

    private int $created = 0;

    private int $updated = 0;

    private int $skipped = 0;

    private array $errors = [];

    private array $agencyById = [];

    private array $agencyByCode = [];

    private array $agencyByName = [];

    private array $executiveById = [];

    private array $executiveByCedula = [];

    private array $executiveByEmail = [];

    private array $executiveByName = [];

    public function __construct(private readonly ?int $actorUserId = null)
    {
        Agency::query()
            ->whereNull('deleted_at')
            ->get(['id', 'bank_code', 'name'])
            ->each(function (Agency $agency): void {
                $this->agencyById[$agency->id] = $agency->id;

                if ($agency->bank_code !== null && $agency->bank_code !== '') {
                    $this->agencyByCode[$this->key($agency->bank_code)] = $agency->id;
                }

                $this->agencyByName[$this->key($agency->name)] = $agency->id;
            });

        Executive::query()
            ->get(['id', 'name', 'cedula', 'email'])
            ->each(function (Executive $executive): void {
                $this->executiveById[$executive->id] = $executive->id;

                if ($executive->cedula !== null && $executive->cedula !== '') {
                    $this->executiveByCedula[$this->key($executive->cedula)] = $executive->id;
                }

                if ($executive->email !== null && $executive->email !== '') {
                    $this->executiveByEmail[$this->key($executive->email)] = $executive->id;
                }

                $this->executiveByName[$this->key($executive->name)] = $executive->id;
            });
    }

    public function headingRow(): int
    {
        return 1;
    }

    public function collection(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = $this->normalize($row->toArray());

            if ($this->isEmptyRow($data)) {
                continue;
            }

            $agencyId = $this->resolveAgencyId($data);
            $executiveId = $this->resolveExecutiveId($data);
            $scheduledDateValue = $this->first($data, [
                'fecha_programada',
                'scheduled_date',
                'fecha_visita',
                'fecha',
            ]);
            $scheduledDate = $this->parseExcelDate($scheduledDateValue);

            $rowErrors = [];
            if (! $agencyId) {
                $rowErrors[] = 'agencia no encontrada';
            }
            if (! $executiveId) {
                $rowErrors[] = 'ejecutivo no encontrado';
            }
            if (! $scheduledDate) {
                $rowErrors[] = 'fecha programada inválida';
            }

            if ($rowErrors !== []) {
                $this->skipped++;
                $this->errors[] = "Fila {$line}: " . implode(', ', $rowErrors);
                continue;
            }

            $startTimeValue = $this->first($data, [
                'hora_inicio',
                'start_time',
                'inicio',
                'hora',
                'hora_visita',
            ]);
            $endTimeValue = $this->first($data, [
                'hora_fin',
                'end_time',
                'fin',
                'hora_salida',
            ]);
            $modalityRaw = strtoupper(trim((string) $this->first($data, ['modalidad', 'modality'])));
            $modality = in_array($modalityRaw, ['VIRTUAL', 'V'], true) ? 'V' : 'P';
            $notes = $this->stringOrNull($this->first($data, ['notas', 'notes', 'observaciones']));
            $targetTeam = $this->stringOrNull($this->first($data, ['equipo_objetivo', 'target_team', 'equipo']));
            $dateString = $scheduledDate->toDateString();

            $existing = AgencyVisit::query()
                ->where('agency_id', $agencyId)
                ->where('executive_id', $executiveId)
                ->whereDate('scheduled_date', $dateString)
                ->first(['id', 'justified_at']);

            if ($existing?->justified_at) {
                $this->skipped++;
                $this->errors[] = "Fila {$line}: la visita ya fue justificada y no puede sobrescribirse.";
                continue;
            }

            $now = now();

            AgencyVisit::upsert([
                [
                    'agency_id' => $agencyId,
                    'executive_id' => $executiveId,
                    'scheduled_date' => $dateString,
                    'start_time' => $this->parseTime($startTimeValue) ?? $this->parseTimeFromDateTime($scheduledDateValue),
                    'end_time' => $this->parseTime($endTimeValue),
                    'modality' => $modality,
                    'target_team' => $targetTeam,
                    'notes' => $notes,
                    'status' => 'scheduled',
                    'is_modified' => (bool) $existing,
                    'modified_at' => $existing ? $now : null,
                    'modified_by' => $existing ? $this->actorUserId : null,
                    'created_by' => $this->actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ], [
                'agency_id',
                'executive_id',
                'scheduled_date',
            ], [
                'start_time',
                'end_time',
                'modality',
                'target_team',
                'notes',
                'is_modified',
                'modified_at',
                'modified_by',
                'updated_at',
            ]);

            if ($existing) {
                $this->updated++;
            } else {
                $this->created++;
            }
        }
    }

    public function summary(): array
    {
        return [
            'inserted' => $this->created,
            'updated' => $this->updated,
            'processed' => $this->created + $this->updated,
            'skipped' => $this->skipped,
            'errors' => array_slice($this->errors, 0, 50),
            'has_more_errors' => count($this->errors) > 50,
        ];
    }

    private function resolveAgencyId(array $data): ?int
    {
        $id = $this->first($data, ['id_agencia', 'agency_id']);
        if ($id !== null && is_numeric($id) && isset($this->agencyById[(int) $id])) {
            return $this->agencyById[(int) $id];
        }

        $code = $this->first($data, ['codigo_agencia', 'bank_code', 'codigo_banco', 'codigo']);
        if ($code !== null && $code !== '') {
            $k = $this->key((string) $code);
            if (isset($this->agencyByCode[$k])) {
                return $this->agencyByCode[$k];
            }
            if (is_numeric($code) && isset($this->agencyById[(int) $code])) {
                return $this->agencyById[(int) $code];
            }
        }

        $name = $this->first($data, ['agencia', 'agency', 'agency_name', 'sucursal', 'ruta_jerarquica']);
        if ($name !== null && $name !== '') {
            $clean = preg_replace('/^[—\-\s]+/u', '', (string) $name);
            if (Str::contains($clean, '/')) {
                $clean = trim(Str::afterLast($clean, '/'));
            }

            return $this->agencyByName[$this->key($clean)] ?? null;
        }

        return null;
    }

    private function resolveExecutiveId(array $data): ?int
    {
        $id = $this->first($data, ['id_ejecutivo', 'executive_id']);
        if ($id !== null && is_numeric($id) && isset($this->executiveById[(int) $id])) {
            return $this->executiveById[(int) $id];
        }

        $cedula = $this->first($data, ['cedula_ejecutivo', 'cedula', 'identificacion']);
        if ($cedula !== null && $cedula !== '') {
            $k = $this->key((string) $cedula);
            if (isset($this->executiveByCedula[$k])) {
                return $this->executiveByCedula[$k];
            }
            if (isset($this->executiveByEmail[$k])) {
                return $this->executiveByEmail[$k];
            }
        }

        $email = $this->first($data, ['correo_ejecutivo', 'email', 'correo']);
        if ($email !== null && $email !== '') {
            $k = $this->key((string) $email);
            if (isset($this->executiveByEmail[$k])) {
                return $this->executiveByEmail[$k];
            }
        }

        $name = $this->first($data, ['ejecutivo', 'nombre_ejecutivo', 'executive', 'nombre']);
        if ($name !== null && $name !== '') {
            return $this->executiveByName[$this->key((string) $name)] ?? null;
        }

        return null;
    }

    private function normalize(array $row): array
    {
        $normalized = [];
        foreach ($row as $key => $value) {
            $normalizedKey = Str::of((string) $key)->ascii()->lower()->replace([' ', '-', '.'], '_')->trim('_')->toString();
            $normalized[$normalizedKey] = is_string($value) ? trim($value) : $value;
        }

        return $normalized;
    }

    private function isEmptyRow(array $data): bool
    {
        foreach ($data as $val) {
            if ($val !== null && $val !== '') {
                return false;
            }
        }

        return true;
    }

    private function first(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null && $data[$key] !== '') {
                return $data[$key];
            }
        }

        return null;
    }

    private function stringOrNull(mixed $val): ?string
    {
        if ($val === null) {
            return null;
        }
        $s = trim((string) $val);

        return $s === '' ? null : $s;
    }

    private function key(string $val): string
    {
        return Str::of($val)->ascii()->lower()->squish()->toString();
    }

    private function parseTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('H:i:s');
        }
        if (is_numeric($value)) {
            $num = (float) $value;
            if ($num >= 0 && $num < 1) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($num))->format('H:i:s');
            }
        }

        try {
            return Carbon::parse(trim((string) $value))->format('H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseTimeFromDateTime(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            $t = Carbon::instance($value)->format('H:i:s');

            return $t === '00:00:00' ? null : $t;
        }
        if (is_numeric($value) && fmod((float) $value, 1.0) > 0.0) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('H:i:s');
        }

        return null;
    }
}
