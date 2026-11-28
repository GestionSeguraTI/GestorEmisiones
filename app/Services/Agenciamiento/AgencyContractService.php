<?php

namespace App\Services\Agenciamiento;

use App\Enums\AgencyContractStatus;
use App\Models\Agenciamiento\AgencyContract;
use App\Models\Agenciamiento\AgencyContractCoverage;
use App\Models\Agenciamiento\AgencyContractLog;
use App\Models\Ramo;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgencyContractService
{
    private const AUDIT_FIELDS = [
        'insurer_id'       => 'Aseguradora',
        'ramo_id'          => 'Ramo',
        'contract_date'    => 'Fecha contrato',
        'new_business_pct' => '% Nuevas',
        'renewal_pct'      => '% Renovación',
        'status'           => 'Estado',
    ];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $sortBy = in_array($filters['sort_by'] ?? '', [
            'contract_date', 'new_business_pct', 'renewal_pct', 'status', 'id',
        ], true) ? $filters['sort_by'] : 'contract_date';

        $sortDir = ($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $requestedPerPage = (int) ($filters['per_page'] ?? 10);
        $perPage = in_array($requestedPerPage, [10, 20, 50, 100], true) ? $requestedPerPage : 10;

        $query = AgencyContract::query()
            ->with([
                'insurer:id,name',
                'ramo:id,name,parent_id',
                'coverages.ramo:id,name,parent_id',
            ]);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->whereHas('insurer', fn ($i) => $i->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('ramo', fn ($r) => $r->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['insurer_id'])) {
            $ids = (array) $filters['insurer_id'];
            $query->whereIn('insurer_id', $ids);
        }

        if (! empty($filters['ramo_id'])) {
            $ids = (array) $filters['ramo_id'];
            $query->whereIn('ramo_id', $ids);
        }

        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== null) {
            $statuses = (array) $filters['status'];
            $query->whereIn('status', $statuses);
        }

        return $query
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data, User $user): AgencyContract
    {
        return DB::transaction(function () use ($data, $user) {
            $parentRamoId = (int) $data['ramo_id'];
            $coverages = $this->normalizeCoverages($data['coverages'] ?? [], $parentRamoId);

            $contract = AgencyContract::create([
                'insurer_id'       => $data['insurer_id'],
                'ramo_id'          => $parentRamoId,
                'contract_date'    => $data['contract_date'],
                'new_business_pct' => $data['new_business_pct'],
                'renewal_pct'      => $data['renewal_pct'],
                'status'           => $data['status'] ?? AgencyContractStatus::Active->value,
                'created_by'       => $user->id,
                'updated_by'       => $user->id,
            ]);

            $this->syncCoverages($contract, $coverages);
            $this->writeLog($contract, $user, 'contract_created', 'Contrato creado', [
                'changes' => $this->diffChanges(null, $contract->fresh(['insurer', 'ramo', 'coverages.ramo'])),
            ]);

            return $contract->fresh(['insurer', 'ramo', 'coverages.ramo', 'logs.user']);
        });
    }

    public function update(AgencyContract $contract, array $data, User $user): AgencyContract
    {
        return DB::transaction(function () use ($contract, $data, $user) {
            $before = $contract->fresh(['insurer', 'ramo', 'coverages.ramo']);
            $parentRamoId = (int) $data['ramo_id'];
            $coverages = $this->normalizeCoverages($data['coverages'] ?? [], $parentRamoId);

            $contract->fill([
                'insurer_id'       => $data['insurer_id'],
                'ramo_id'          => $parentRamoId,
                'contract_date'    => $data['contract_date'],
                'new_business_pct' => $data['new_business_pct'],
                'renewal_pct'      => $data['renewal_pct'],
                'status'           => $data['status'],
                'updated_by'       => $user->id,
            ]);
            $contract->save();

            $this->syncCoverages($contract, $coverages);
            $after = $contract->fresh(['insurer', 'ramo', 'coverages.ramo']);
            $changes = $this->diffChanges($before, $after);

            if ($changes !== []) {
                $this->writeLog($contract, $user, 'contract_updated', 'Contrato actualizado', [
                    'changes' => $changes,
                ]);
            }

            return $after->load(['insurer', 'ramo', 'logs.user']);
        });
    }

    public function setStatus(AgencyContract $contract, AgencyContractStatus $status, User $user): AgencyContract
    {
        return DB::transaction(function () use ($contract, $status, $user) {
            $before = $contract->status?->value ?? (string) $contract->getOriginal('status');
            if ($before === $status->value) {
                return $contract->fresh(['insurer', 'ramo', 'coverages.ramo', 'logs.user']);
            }

            $contract->status = $status;
            $contract->updated_by = $user->id;
            $contract->save();

            $this->writeLog($contract, $user, 'status_change', 'Cambio de estado', [
                'changes' => [[
                    'field' => 'status',
                    'label' => 'Estado',
                    'old'   => $before === AgencyContractStatus::Active->value ? 'Activo' : 'Inactivo',
                    'new'   => $status === AgencyContractStatus::Active ? 'Activo' : 'Inactivo',
                ]],
            ]);

            return $contract->fresh(['insurer', 'ramo', 'coverages.ramo', 'logs.user']);
        });
    }

    public function delete(AgencyContract $contract): void
    {
        DB::transaction(function () use ($contract) {
            $contract->coverages()->delete();
            $contract->delete();
        });
    }

    /**
     * @return list<array{ramo_id:int,agreement_pct:mixed,new_business_pct:mixed,renewal_pct:mixed}>
     */
    private function normalizeCoverages(array $rows, int $parentRamoId): array
    {
        $normalized = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $ramoId = (int) ($row['ramo_id'] ?? 0);
            if ($ramoId <= 0) {
                continue;
            }

            if (isset($seen[$ramoId])) {
                throw ValidationException::withMessages([
                    "coverages.{$index}.ramo_id" => 'La cobertura ya está asociada al contrato.',
                ]);
            }

            $child = Ramo::query()->find($ramoId);
            if (! $child || (int) $child->parent_id !== $parentRamoId) {
                throw ValidationException::withMessages([
                    "coverages.{$index}.ramo_id" => 'La cobertura no pertenece al ramo principal seleccionado.',
                ]);
            }

            $seen[$ramoId] = true;
            $normalized[] = [
                'ramo_id'          => $ramoId,
                'agreement_pct'    => $row['agreement_pct'],
                'new_business_pct' => $row['new_business_pct'],
                'renewal_pct'      => $row['renewal_pct'],
            ];
        }

        return $normalized;
    }

    private function syncCoverages(AgencyContract $contract, array $coverages): void
    {
        $contract->coverages()->delete();

        foreach ($coverages as $row) {
            AgencyContractCoverage::create([
                'agency_contract_id' => $contract->id,
                'ramo_id'            => $row['ramo_id'],
                'agreement_pct'      => $row['agreement_pct'],
                'new_business_pct'   => $row['new_business_pct'],
                'renewal_pct'        => $row['renewal_pct'],
            ]);
        }
    }

    private function writeLog(AgencyContract $contract, User $user, string $type, string $body, array $metadata): void
    {
        AgencyContractLog::create([
            'agency_contract_id' => $contract->id,
            'user_id'            => $user->id,
            'type'               => $type,
            'body'               => $body,
            'metadata'           => $metadata,
        ]);
    }

    private function diffChanges(?AgencyContract $before, AgencyContract $after): array
    {
        $changes = [];

        foreach (self::AUDIT_FIELDS as $field => $label) {
            $old = $before ? $this->scalarValue($before, $field) : null;
            $new = $this->scalarValue($after, $field);
            if ((string) $old === (string) $new) {
                continue;
            }
            $changes[] = [
                'field' => $field,
                'label' => $label,
                'old'   => $old,
                'new'   => $new,
            ];
        }

        $oldCoverages = $this->coverageFingerprint($before);
        $newCoverages = $this->coverageFingerprint($after);
        if ($oldCoverages !== $newCoverages) {
            $changes[] = [
                'field' => 'coverages',
                'label' => 'Coberturas',
                'old'   => $oldCoverages !== '' ? $oldCoverages : null,
                'new'   => $newCoverages !== '' ? $newCoverages : null,
            ];
        }

        return $changes;
    }

    private function scalarValue(AgencyContract $contract, string $field): mixed
    {
        $value = $contract->{$field};
        if ($field === 'status') {
            $raw = $value instanceof AgencyContractStatus ? $value->value : (string) $value;

            return $raw === AgencyContractStatus::Active->value ? 'Activo' : 'Inactivo';
        }
        if ($field === 'insurer_id') {
            return $contract->insurer?->name ?? (string) $value;
        }
        if ($field === 'ramo_id') {
            return $contract->ramo?->name ?? (string) $value;
        }
        if ($field === 'contract_date') {
            return optional($contract->contract_date)?->format('Y-m-d');
        }
        if (in_array($field, ['new_business_pct', 'renewal_pct'], true)) {
            return number_format((float) $value, 2, '.', '').'%';
        }

        return $value;
    }

    private function coverageFingerprint(?AgencyContract $contract): string
    {
        if (! $contract) {
            return '';
        }

        return $contract->coverages
            ->sortBy(fn (AgencyContractCoverage $row) => mb_strtoupper((string) ($row->ramo?->name ?? $row->ramo_id)))
            ->values()
            ->map(function (AgencyContractCoverage $row) {
                $name = trim((string) ($row->ramo?->name ?? '')) ?: ('#'.$row->ramo_id);
                $acuerdo = $row->agreement_pct === null
                    ? '—'
                    : number_format((float) $row->agreement_pct, 2, '.', '').'%';
                $nuevas = number_format((float) $row->new_business_pct, 2, '.', '');
                $renovacion = number_format((float) $row->renewal_pct, 2, '.', '');

                return "{$name} — Acuerdo {$acuerdo} / Nuevas {$nuevas}% / Renovación {$renovacion}%";
            })
            ->implode("\n");
    }

    /**
     * Consulta de comisión aplicable para CRM (solo contratos activos).
     *
     * Con coberturas: commission_pct = SUM((agreement_pct/100) * commission_cobertura)
     * cuando las subdivisiones suman ~100%.
     *
     * @return array<string, mixed>
     */
    public function resolveApplicableCommission(int $insurerId, int $ramoId, ?string $opportunityTypeSlug): array
    {
        $empty = [
            'found'                  => false,
            'has_coverages'          => false,
            'contract_id'            => null,
            'business_type'          => null,
            'business_type_label'    => null,
            'commission_pct'         => null,
            'header_commission_pct'  => null,
            'can_autofill'           => false,
            'subdivisions_sum'       => null,
            'subdivisions_valid'     => null,
            'message'                => 'No existe un contrato de agenciamiento activo configurado para la aseguradora y ramo seleccionados.',
            'coverages'              => [],
        ];

        if ($insurerId <= 0 || $ramoId <= 0) {
            return $empty;
        }

        $businessType = $this->mapOpportunityTypeSlug($opportunityTypeSlug);
        $contractRamoId = $this->resolveContractRamoId($ramoId);

        $contract = AgencyContract::query()
            ->active()
            ->with(['coverages.ramo:id,name,parent_id'])
            ->where('insurer_id', $insurerId)
            ->where('ramo_id', $contractRamoId)
            ->first();

        if (! $contract) {
            return $empty;
        }

        $headerPct = $businessType === 'renewal'
            ? $contract->renewal_pct
            : ($businessType === 'new' ? $contract->new_business_pct : null);

        $coverages = $contract->coverages
            ->sortBy(fn (AgencyContractCoverage $row) => mb_strtoupper((string) ($row->ramo?->name ?? $row->ramo_id)))
            ->values()
            ->map(function (AgencyContractCoverage $row) use ($businessType) {
                $commission = $businessType === 'renewal'
                    ? $row->renewal_pct
                    : ($businessType === 'new' ? $row->new_business_pct : null);

                return [
                    'ramo_id'        => (int) $row->ramo_id,
                    'name'           => trim((string) ($row->ramo?->name ?? '')) ?: ('#'.$row->ramo_id),
                    'agreement_pct'  => $row->agreement_pct === null
                        ? null
                        : $this->formatPct((float) $row->agreement_pct),
                    'commission_pct' => $commission === null
                        ? null
                        : $this->formatPct((float) $commission),
                ];
            })
            ->all();

        $hasCoverages = $coverages !== [];
        $businessLabel = match ($businessType) {
            'new'     => 'negocio nuevo',
            'renewal' => 'renovación',
            default   => null,
        };

        $headerFormatted = $headerPct === null ? null : $this->formatPct((float) $headerPct);

        if (! $hasCoverages) {
            return [
                'found'                 => true,
                'has_coverages'         => false,
                'contract_id'           => (int) $contract->id,
                'business_type'         => $businessType,
                'business_type_label'   => $businessLabel,
                'commission_pct'        => $headerFormatted,
                'header_commission_pct' => $headerFormatted,
                'can_autofill'          => $headerFormatted !== null,
                'subdivisions_sum'      => null,
                'subdivisions_valid'    => null,
                'message'               => null,
                'coverages'             => [],
            ];
        }

        $weighted = $this->computeWeightedCommission($coverages);
        $message = null;
        $commissionPct = null;
        $canAutofill = false;

        if ($businessType === null) {
            $message = 'Contrato activo encontrado. Seleccione tipo Nuevo o Renovación para obtener el porcentaje aplicable.';
        } elseif (! $weighted['complete']) {
            $message = 'El contrato tiene coberturas incompletas (falta subdivisión o comisión).';
        } elseif (! $weighted['subdivisions_valid']) {
            $message = 'Las subdivisiones del contrato de agenciamiento no completan el 100% requerido (suma actual: '
                .$this->formatPct($weighted['subdivisions_sum']).'%). '
                .'No se aplica un porcentaje automático hasta corregir la configuración.';
        } else {
            $commissionPct = $this->formatPct($weighted['effective_pct']);
            $canAutofill = true;
        }

        return [
            'found'                 => true,
            'has_coverages'         => true,
            'contract_id'           => (int) $contract->id,
            'business_type'         => $businessType,
            'business_type_label'   => $businessLabel,
            'commission_pct'        => $commissionPct,
            'header_commission_pct' => $headerFormatted,
            'can_autofill'          => $canAutofill,
            'subdivisions_sum'      => $this->formatPct($weighted['subdivisions_sum']),
            'subdivisions_valid'    => $weighted['subdivisions_valid'],
            'message'               => $message,
            'coverages'             => $coverages,
        ];
    }

    /**
     * Desglose monetario a partir de una resolución contractual ya obtenida.
     * No consulta BD: usa agreement_pct / commission_pct del payload.
     *
     * @param  array<string, mixed>  $resolution
     * @return array<string, mixed>
     */
    public function attachMonetaryBreakdown(array $resolution, float $netPremium): array
    {
        $net = max(0.0, $netPremium);
        $coverages = is_array($resolution['coverages'] ?? null) ? $resolution['coverages'] : [];

        if (! ($resolution['found'] ?? false) || $coverages === []) {
            $resolution['agency_commission_amount'] = null;
            if (($resolution['can_autofill'] ?? false) && ($resolution['commission_pct'] ?? null) !== null && $net > 0) {
                $resolution['agency_commission_amount'] = $this->formatMoney(
                    $net * ((float) $resolution['commission_pct'] / 100)
                );
            }

            return $resolution;
        }

        $rows = [];
        $totalCommission = 0.0;

        foreach ($coverages as $row) {
            $agreement = $row['agreement_pct'] !== null ? (float) $row['agreement_pct'] : null;
            $commission = $row['commission_pct'] !== null ? (float) $row['commission_pct'] : null;
            $assigned = ($agreement !== null && $net > 0) ? ($net * ($agreement / 100)) : null;
            $amount = ($assigned !== null && $commission !== null)
                ? ($assigned * ($commission / 100))
                : null;

            if ($amount !== null) {
                $totalCommission += $amount;
            }

            $rows[] = array_merge($row, [
                'assigned_premium'  => $assigned === null ? null : $this->formatMoney($assigned),
                'commission_amount' => $amount === null ? null : $this->formatMoney($amount),
            ]);
        }

        $resolution['coverages'] = $rows;
        $resolution['agency_commission_amount'] = ($net > 0 && ($resolution['can_autofill'] ?? false))
            ? $this->formatMoney($totalCommission)
            : null;

        return $resolution;
    }

    /**
     * @param  list<array{agreement_pct:?string,commission_pct:?string}>  $coverages
     * @return array{complete:bool,subdivisions_sum:float,subdivisions_valid:bool,effective_pct:float}
     */
    public function computeWeightedCommission(array $coverages): array
    {
        $sumAgreement = 0.0;
        $effective = 0.0;
        $complete = true;

        foreach ($coverages as $row) {
            if ($row['agreement_pct'] === null || $row['commission_pct'] === null) {
                $complete = false;
                continue;
            }

            $agreement = (float) $row['agreement_pct'];
            $commission = (float) $row['commission_pct'];
            $sumAgreement += $agreement;
            $effective += ($agreement / 100) * $commission;
        }

        $valid = $complete && abs($sumAgreement - 100.0) <= self::SUBDIVISION_TOLERANCE;

        return [
            'complete'           => $complete,
            'subdivisions_sum'   => $sumAgreement,
            'subdivisions_valid' => $valid,
            'effective_pct'      => $effective,
        ];
    }

    private const SUBDIVISION_TOLERANCE = 0.01;

    private function formatPct(float $value): string
    {
        return number_format($value, 4, '.', '');
    }

    private function formatMoney(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    private function mapOpportunityTypeSlug(?string $slug): ?string
    {
        $slug = mb_strtolower(trim((string) $slug));

        return match ($slug) {
            'nuevo'      => 'new',
            'renovacion' => 'renewal',
            default      => null,
        };
    }

    /**
     * Cabecera de agenciamiento usa ramo raíz. Si CRM envía un hijo, se resuelve al padre.
     */
    private function resolveContractRamoId(int $ramoId): int
    {
        $ramo = Ramo::query()->find($ramoId);
        if (! $ramo) {
            return $ramoId;
        }

        return $ramo->parent_id ? (int) $ramo->parent_id : (int) $ramo->id;
    }
}
