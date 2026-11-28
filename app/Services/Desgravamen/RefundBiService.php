<?php

namespace App\Services\Desgravamen;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefundBiService
{
    private const NONE = 'none';

    private const STATUSES = [
        '1' => 'PENDIENTE',
        '2' => 'LIQUIDADO',
        '3' => 'NO APLICA',
    ];

    private const MONTHS = [
        1  => 'Enero',
        2  => 'Febrero',
        3  => 'Marzo',
        4  => 'Abril',
        5  => 'Mayo',
        6  => 'Junio',
        7  => 'Julio',
        8  => 'Agosto',
        9  => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    public function filters(array $input): array
    {
        $currentYear = Carbon::now()->year;
        $year = filter_var($input['year'] ?? $currentYear, FILTER_VALIDATE_INT);
        $year = $year && $year >= 2000 && $year <= $currentYear ? $year : $currentYear;

        $months = $this->integerSelection($input['months'] ?? [], 1, 12);
        if ($year === $currentYear) {
            $months = array_values(array_filter($months, fn (int $month) => $month <= Carbon::now()->month));
        }

        return [
            'year'         => $year,
            'months'       => $months,
            'regional_ids' => $this->dimensionSelection($input['regional_ids'] ?? []),
            'status_ids'   => array_values(array_filter(
                $this->stringSelection($input['status_ids'] ?? []),
                fn (string $status) => isset(self::STATUSES[$status])
            )),
            'insurer_ids' => $this->dimensionSelection($input['insurer_ids'] ?? []),
        ];
    }

    public function options(int $year): array
    {
        $currentYear = Carbon::now()->year;
        $lastMonth = $year === $currentYear ? Carbon::now()->month : 12;

        $years = DB::table('refund_requests')
            ->whereNotNull('request_date_ba_gs')
            ->selectRaw('YEAR(request_date_ba_gs) as year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($value) => (int) $value)
            ->push($currentYear)
            ->unique()
            ->sortDesc()
            ->values();

        $regionals = $this->queryForYear($year)
            ->selectRaw("usr.regionalId as value, CASE WHEN usr.regionalId IS NULL THEN 'Sin regional' ELSE COALESCE(reg.nombre, CONCAT('Regional #', usr.regionalId)) END as label")
            ->groupBy('usr.regionalId', 'reg.nombre')
            ->orderByRaw('reg.nombre IS NULL, reg.nombre')
            ->get()
            ->map(fn ($row) => [
                'value' => $row->value === null ? self::NONE : (string) $row->value,
                'label' => $row->label,
            ]);

        $insurers = $this->queryForYear($year)
            ->selectRaw("r.insurer_id as value, CASE WHEN r.insurer_id IS NULL THEN 'Sin aseguradora' ELSE COALESCE(p.name, CONCAT('Aseguradora #', r.insurer_id)) END as label")
            ->groupBy('r.insurer_id', 'p.name')
            ->orderByRaw('p.name IS NULL, p.name')
            ->get()
            ->map(fn ($row) => [
                'value' => $row->value === null ? self::NONE : (string) $row->value,
                'label' => $row->label,
            ]);

        return [
            'years'  => $years,
            'months' => collect(self::MONTHS)
                ->take($lastMonth)
                ->map(fn (string $label, int $value) => compact('value', 'label'))
                ->values(),
            'regionals' => $regionals,
            'statuses'  => collect(self::STATUSES)
                ->map(fn (string $label, string $value) => compact('value', 'label'))
                ->values(),
            'insurers' => $insurers,
        ];
    }

    public function dashboard(array $filters): array
    {
        $query = $this->filteredQuery($filters);
        $summary = (clone $query)
            ->selectRaw('COUNT(r.id) as request_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN r.refund_status = '2' THEN r.settled_amount ELSE 0 END), 0) as liquidated_amount")
            ->first();

        return [
            'summary' => [
                'request_count'     => (int) ($summary->request_count ?? 0),
                'liquidated_amount' => round((float) ($summary->liquidated_amount ?? 0), 2),
            ],
            'monthly'               => $this->monthly($query, $filters),
            'regional'              => $this->regional($query),
            'statuses'              => $this->statuses($query, $filters['status_ids']),
            'response_by_regional'  => $this->responseByRegional($query),
            'response_distribution' => $this->responseDistribution($query),
            'response_omitted'      => $this->responseOmitted($query),
        ];
    }

    private function monthly(Builder $query, array $filters): Collection
    {
        $rows = (clone $query)
            ->selectRaw('MONTH(r.request_date_ba_gs) as month')
            ->selectRaw('COUNT(r.id) as request_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN r.refund_status = '2' THEN r.settled_amount ELSE 0 END), 0) as liquidated_amount")
            ->groupByRaw('MONTH(r.request_date_ba_gs)')
            ->get()
            ->keyBy(fn ($row) => (int) $row->month);

        $months = $filters['months'];
        if ($months === []) {
            $lastMonth = $filters['year'] === Carbon::now()->year ? Carbon::now()->month : 12;
            $months = range(1, $lastMonth);
        }

        return collect($months)->sort()->values()->map(function (int $month) use ($rows) {
            $row = $rows->get($month);

            return [
                'month'             => $month,
                'label'             => self::MONTHS[$month],
                'request_count'     => (int) ($row->request_count ?? 0),
                'liquidated_amount' => round((float) ($row->liquidated_amount ?? 0), 2),
            ];
        });
    }

    private function regional(Builder $query): Collection
    {
        return (clone $query)
            ->selectRaw("usr.regionalId as regional_id, CASE WHEN usr.regionalId IS NULL THEN 'Sin regional' ELSE COALESCE(reg.nombre, CONCAT('Regional #', usr.regionalId)) END as label")
            ->selectRaw('COUNT(r.id) as request_count')
            ->groupBy('usr.regionalId', 'reg.nombre')
            ->orderByDesc('request_count')
            ->get()
            ->map(fn ($row) => [
                'regional_id'   => $row->regional_id === null ? self::NONE : (string) $row->regional_id,
                'label'         => $row->label,
                'request_count' => (int) $row->request_count,
            ]);
    }

    private function statuses(Builder $query, array $selectedStatuses): Collection
    {
        $rows = (clone $query)
            ->select('r.refund_status')
            ->selectRaw('COUNT(r.id) as request_count')
            ->selectRaw('COALESCE(SUM(r.settled_amount), 0) as total_amount')
            ->groupBy('r.refund_status')
            ->get();
        $rows = $rows->keyBy(fn ($row) => (string) $row->refund_status);
        $total = max(1, (int) $rows->sum('request_count'));
        $visibleStatuses = $selectedStatuses === [] ? array_keys(self::STATUSES) : $selectedStatuses;

        return collect($visibleStatuses)->map(function (string $status) use ($rows, $total) {
            $row = $rows->get($status);
            $count = (int) ($row->request_count ?? 0);

            return [
                'status_id'     => $status,
                'label'         => self::STATUSES[$status],
                'request_count' => $count,
                'percentage'    => round(($count / $total) * 100, 2),
                'total_amount'  => round((float) ($row->total_amount ?? 0), 2),
            ];
        })->values();
    }

    private function responseByRegional(Builder $query): Collection
    {
        $rows = $this->validResponseQuery($query)
            ->selectRaw("usr.regionalId as regional_id, CASE WHEN usr.regionalId IS NULL THEN 'Sin regional' ELSE COALESCE(reg.nombre, CONCAT('Regional #', usr.regionalId)) END as label")
            ->selectRaw('COUNT(r.id) as request_count')
            ->selectRaw('AVG(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as average_days')
            ->selectRaw('STDDEV_POP(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as standard_deviation')
            ->selectRaw('MIN(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as minimum_days')
            ->selectRaw('MAX(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as maximum_days')
            ->groupBy('usr.regionalId', 'reg.nombre')
            ->orderBy('reg.nombre')
            ->get()
            ->map(fn ($row) => [
                'regional_id'        => $row->regional_id === null ? self::NONE : (string) $row->regional_id,
                'label'              => $row->label,
                'request_count'      => (int) $row->request_count,
                'average_days'       => round((float) $row->average_days, 2),
                'standard_deviation' => round((float) $row->standard_deviation, 2),
                'minimum_days'       => (int) $row->minimum_days,
                'maximum_days'       => (int) $row->maximum_days,
            ]);

        $total = $this->validResponseQuery($query)
            ->selectRaw('COUNT(r.id) as request_count')
            ->selectRaw('AVG(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as average_days')
            ->selectRaw('STDDEV_POP(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as standard_deviation')
            ->selectRaw('MIN(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as minimum_days')
            ->selectRaw('MAX(DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)) as maximum_days')
            ->first();

        if (($total->request_count ?? 0) > 0) {
            $rows->push([
                'regional_id'        => 'total',
                'label'              => 'Total',
                'request_count'      => (int) $total->request_count,
                'average_days'       => round((float) $total->average_days, 2),
                'standard_deviation' => round((float) $total->standard_deviation, 2),
                'minimum_days'       => (int) $total->minimum_days,
                'maximum_days'       => (int) $total->maximum_days,
            ]);
        }

        return $rows;
    }

    private function responseDistribution(Builder $query): array
    {
        $days = 'DATEDIFF(r.transfer_sent_date, r.request_date_ba_gs)';
        $row = $this->validResponseQuery($query)
            ->selectRaw("SUM(CASE WHEN {$days} BETWEEN 0 AND 5 THEN 1 ELSE 0 END) as bucket_0_5")
            ->selectRaw("SUM(CASE WHEN {$days} BETWEEN 6 AND 10 THEN 1 ELSE 0 END) as bucket_6_10")
            ->selectRaw("SUM(CASE WHEN {$days} BETWEEN 11 AND 15 THEN 1 ELSE 0 END) as bucket_11_15")
            ->selectRaw("SUM(CASE WHEN {$days} BETWEEN 16 AND 30 THEN 1 ELSE 0 END) as bucket_16_30")
            ->selectRaw("SUM(CASE WHEN {$days} > 30 THEN 1 ELSE 0 END) as bucket_over_30")
            ->first();

        return [
            ['label' => '0-5 días', 'request_count' => (int) ($row->bucket_0_5 ?? 0)],
            ['label' => '6-10 días', 'request_count' => (int) ($row->bucket_6_10 ?? 0)],
            ['label' => '11-15 días', 'request_count' => (int) ($row->bucket_11_15 ?? 0)],
            ['label' => '16-30 días', 'request_count' => (int) ($row->bucket_16_30 ?? 0)],
            ['label' => 'Más de 30', 'request_count' => (int) ($row->bucket_over_30 ?? 0)],
        ];
    }

    private function responseOmitted(Builder $query): int
    {
        return (clone $query)
            ->where('r.refund_status', '2')
            ->where(function (Builder $query) {
                $query->whereNull('r.transfer_sent_date')
                    ->orWhereNull('r.request_date_ba_gs')
                    ->orWhereColumn('r.transfer_sent_date', '<', 'r.request_date_ba_gs');
            })
            ->count('r.id');
    }

    private function validResponseQuery(Builder $query): Builder
    {
        return (clone $query)
            ->where('r.refund_status', '2')
            ->whereNotNull('r.transfer_sent_date')
            ->whereColumn('r.transfer_sent_date', '>=', 'r.request_date_ba_gs');
    }

    private function filteredQuery(array $filters): Builder
    {
        $query = $this->queryForYear($filters['year']);

        if ($filters['months'] !== []) {
            $query->whereIn(DB::raw('MONTH(r.request_date_ba_gs)'), $filters['months']);
        }

        if ($filters['status_ids'] !== []) {
            $query->whereIn('r.refund_status', $filters['status_ids']);
        }

        $this->applyNullableDimension($query, 'usr.regionalId', $filters['regional_ids']);
        $this->applyNullableDimension($query, 'r.insurer_id', $filters['insurer_ids']);

        return $query;
    }

    private function queryForYear(int $year): Builder
    {
        $query = DB::table('refund_requests as r')
            ->leftJoin('users as usr', 'r.created_by', '=', 'usr.id')
            ->leftJoin('regionales as reg', 'usr.regionalId', '=', 'reg.id')
            ->leftJoin('proveedores as p', 'r.insurer_id', '=', 'p.id')
            ->whereNotNull('r.request_date_ba_gs')
            ->whereYear('r.request_date_ba_gs', $year);

        if ($year === Carbon::now()->year) {
            $query->whereDate('r.request_date_ba_gs', '<=', Carbon::today());
        }

        return $query;
    }

    private function applyNullableDimension(Builder $query, string $column, array $values): void
    {
        if ($values === []) {
            return;
        }

        $includeNull = in_array(self::NONE, $values, true);
        $ids = array_values(array_filter($values, fn (string $value) => $value !== self::NONE));

        $query->where(function (Builder $query) use ($column, $ids, $includeNull) {
            if ($ids !== []) {
                $query->whereIn($column, $ids);
            }

            if ($includeNull) {
                $ids === [] ? $query->whereNull($column) : $query->orWhereNull($column);
            }
        });
    }

    private function integerSelection(mixed $value, int $min, int $max): array
    {
        return collect($this->stringSelection($value))
            ->filter(fn (string $item) => ctype_digit($item))
            ->map(fn (string $item) => (int) $item)
            ->filter(fn (int $item) => $item >= $min && $item <= $max)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function dimensionSelection(mixed $value): array
    {
        return collect($this->stringSelection($value))
            ->filter(fn (string $item) => $item === self::NONE || ctype_digit($item))
            ->unique()
            ->values()
            ->all();
    }

    private function stringSelection(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);

        return collect($items)
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn (string $item) => $item !== '')
            ->values()
            ->all();
    }
}
