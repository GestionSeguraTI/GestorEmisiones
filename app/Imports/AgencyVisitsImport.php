<?php

namespace App\Imports;

use App\Imports\Concerns\ParsesExcelDates;
use App\Models\General\Agency;
use App\Models\AgencyVisit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class AgencyVisitsImport implements ToCollection, WithHeadingRow
{
    use ParsesExcelDates;

    private int $inserted = 0;

    private int $skipped = 0;

    private array $errors = [];

    private array $agencyById = [];

    private array $agencyByCode = [];

    private array $agencyByName = [];

    private array $userById = [];

    private array $userByEmail = [];

    private array $userByIdentification = [];

    public function __construct(private readonly int $insurerId)
    {
        Agency::query()
            ->get(['id', 'bank_code', 'name'])
            ->each(function (Agency $agency) {
                $this->agencyById[$agency->id] = $agency->id;

                if ($agency->bank_code !== null && $agency->bank_code !== '') {
                    $this->agencyByCode[$this->key($agency->bank_code)] = $agency->id;
                }

                $this->agencyByName[$this->key($agency->name)] = $agency->id;
            });

        User::query()
            ->get(['id', 'email', 'identificacion'])
            ->each(function (User $user) {
                $this->userById[$user->id] = $user->id;

                if ($user->email !== null && $user->email !== '') {
                    $this->userByEmail[$this->key($user->email)] = $user->id;
                }

                if ($user->identificacion !== null && $user->identificacion !== '') {
                    $this->userByIdentification[$this->key($user->identificacion)] = $user->id;
                }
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
            $userId = $this->resolveUserId($data);
            $scheduledDateValue = $this->first($data, [
                'scheduled_date',
                'fecha_programada',
                'fecha_visita',
                'fecha',
            ]);
            $scheduledDate = $this->parseExcelDate($scheduledDateValue);
            $startTimeValue = $this->first($data, [
                'start_time',
                'hora_inicio',
                'inicio',
                'hora',
                'hora_visita',
                'hora_de_visita',
                'hora_inicio_visita',
                'hora_de_inicio',
                'horario',
                'horario_visita',
                'horario_de_visita',
            ]);

            $rowErrors = [];

            if (! $agencyId) {
                $rowErrors[] = 'agencia no encontrada';
            }

            if (! $userId) {
                $rowErrors[] = 'usuario no encontrado';
            }

            if (! $scheduledDate) {
                $rowErrors[] = 'fecha programada inválida';
            }

            if ($rowErrors !== []) {
                $this->skipped++;
                $this->errors[] = "Fila {$line}: " . implode(', ', $rowErrors);
                continue;
            }

            $endTimeValue = $this->first($data, [
                'end_time',
                'hora_fin',
                'fin',
                'hora_salida',
                'hora_checkout',
                'hora_fin_visita',
                'hora_de_fin',
            ]);

            AgencyVisit::upsert([
                [
                    'insurer_id' => $this->insurerId,
                    'agency_id' => $agencyId,
                    'user_id' => $userId,
                    'scheduled_date' => $scheduledDate->toDateString(),
                    'start_time' => $this->parseTime($startTimeValue)
                        ?? $this->parseTimeFromDateTime($scheduledDateValue),
                    'end_time' => $this->parseTime($endTimeValue),
                    'target_team' => $this->stringOrNull($this->first($data, ['target_team', 'equipo_objetivo', 'equipo'])),
                    'status' => $this->stringOrNull($this->first($data, ['status', 'estado'])) ?? 'scheduled',
                    'checkin_at' => $this->parseDateTime($this->first($data, ['checkin_at', 'check_in_at', 'checkin', 'entrada'])),
                    'checkout_at' => $this->parseDateTime($this->first($data, ['checkout_at', 'check_out_at', 'checkout', 'salida'])),
                    'notes' => $this->stringOrNull($this->first($data, ['notes', 'notas', 'observaciones'])),
                    'modality' => match (strtoupper(trim((string) $this->first($data, ['modalidad'])))) {
                        'VIRTUAL', 'V' => 'V',
                        'PRESENCIAL', 'P' => 'P',
                        default => 'P',
                    },
                    'created_at' => now(),
                ],
            ], [
                'insurer_id',
                'agency_id',
                'user_id',
                'scheduled_date',
            ], [
                'start_time',
                'end_time',
                'target_team',
            ]);

            $this->inserted++;
        }
    }

    public function summary(): array
    {
        return [
            'inserted' => $this->inserted,
            'skipped' => $this->skipped,
            'errors' => array_slice($this->errors, 0, 50),
            'has_more_errors' => count($this->errors) > 50,
        ];
    }

    private function normalize(array $row): array
    {
        $out = [];

        foreach ($row as $key => $value) {
            $normalizedKey = Str::of((string) $key)
                ->lower()
                ->ascii()
                ->replaceMatches('/[^a-z0-9]+/', '_')
                ->trim('_')
                ->toString();

            $out[$normalizedKey] = is_string($value) ? trim($value) : $value;
        }

        return $out;
    }

    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function resolveAgencyId(array $row): ?int
    {
        $id = $this->first($row, ['agency_id', 'id_agencia']);
        if ($id !== null && $id !== '' && isset($this->agencyById[(int) $id])) {
            return (int) $id;
        }

        $code = $this->first($row, ['agency_bank_code', 'bank_code', 'codigo_agencia', 'codigo']);
        if ($code !== null && $code !== '') {
            return $this->agencyByCode[$this->key($code)] ?? null;
        }

        $name = $this->first($row, ['agency_name', 'agencia', 'nombre_agencia', 'sucursal']);

        return $name !== null && $name !== ''
            ? ($this->agencyByName[$this->key($name)] ?? null)
            : null;
    }

    private function resolveUserId(array $row): ?int
    {
        $id = $this->first($row, ['user_id', 'id_usuario']);
        if ($id !== null && $id !== '' && isset($this->userById[(int) $id])) {
            return (int) $id;
        }

        $email = $this->first($row, ['user_email', 'email', 'correo']);
        if ($email !== null && $email !== '') {
            return $this->userByEmail[$this->key($email)] ?? null;
        }

        $identification = $this->first($row, ['identificacion', 'cedula', 'documento']);

        return $identification !== null && $identification !== ''
            ? ($this->userByIdentification[$this->key($identification)] ?? null)
            : null;
    }

    private function first(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return null;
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
            if ((float) $value >= 0 && (float) $value < 1) {
                try {
                    return Carbon::instance(ExcelDate::excelToDateTimeObject($value))->format('H:i:s');
                } catch (\Throwable) {
                    return null;
                }
            }

            $compact = preg_replace('/\D/', '', (string) $value);

            if (strlen($compact) >= 3 && strlen($compact) <= 4) {
                $hours = (int) substr($compact, 0, -2);
                $minutes = (int) substr($compact, -2);

                if ($hours >= 0 && $hours <= 23 && $minutes >= 0 && $minutes <= 59) {
                    return sprintf('%02d:%02d:00', $hours, $minutes);
                }
            }

            if ((float) $value >= 0 && (float) $value <= 23 && ! str_contains((string) $value, '.')) {
                return sprintf('%02d:00:00', (int) $value);
            }

            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($value))->format('H:i:s');
            } catch (\Throwable) {
                return null;
            }
        }

        $cleanValue = Str::of((string) $value)
            ->replace(['h', 'H', '.'], [':', ':', ':'])
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->toString();

        foreach (['H:i:s', 'H:i', 'G:i', 'g:i A', 'g:i a'] as $format) {
            try {
                return Carbon::createFromFormat($format, $cleanValue)->format('H:i:s');
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($cleanValue)->format('H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseTimeFromDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('H:i:s');
        }

        if (is_numeric($value)) {
            try {
                $date = Carbon::instance(ExcelDate::excelToDateTimeObject($value));

                return $date->format('H:i:s') === '00:00:00' ? null : $date->format('H:i:s');
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            $date = Carbon::parse((string) $value);

            return $date->format('H:i:s') === '00:00:00' ? null : $date->format('H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateTimeString();
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($value))->toDateTimeString();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse((string) $value)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function key(mixed $value): string
    {
        return Str::of((string) $value)->lower()->ascii()->squish()->toString();
    }
}
