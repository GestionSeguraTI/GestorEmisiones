<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefundCommissionService
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];
    private const STATUS_OPTIONS = ['1', '2', '3'];

    public function filters(array $filters): array
    {
        $status = $filters['refund_status'] ?? $filters['status'] ?? [];
        if (!is_array($status)) {
            $status = trim((string) $status) === '' ? [] : explode(',', (string) $status);
        }
        $status = array_values(array_unique(array_filter(
            array_map(static fn ($value) => trim((string) $value), $status),
            static fn ($value) => in_array($value, self::STATUS_OPTIONS, true)
        )));

        $sortBy = (string) ($filters['sort_by'] ?? 'request_date_ba_gs');
        $sortable = $this->sortableColumns();
        if (!array_key_exists($sortBy, $sortable)) {
            $sortBy = 'request_date_ba_gs';
        }

        $sortDirection = strtolower((string) ($filters['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = (int) ($filters['per_page'] ?? 10);
        if (!in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 10;
        }

        $insurerIds = $filters['insurer_id'] ?? [];
        if (!is_array($insurerIds)) {
            $insurerIds = trim((string) $insurerIds) === '' ? [] : explode(',', (string) $insurerIds);
        }
        $insurerIds = array_values(array_unique(array_filter(array_map('intval', $insurerIds), static fn ($id) => $id > 0)));
        if ($insurerIds) {
            $insurerIds = DB::table('proveedores')->whereIn('id', $insurerIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return [
            'search' => isset($filters['search']) ? trim((string) $filters['search']) : null,
            'refund_status' => $status,
            'insurer_id' => $insurerIds,
            'request_date_ba_gs' => $this->dateRangeFilter($filters, 'request_date_ba_gs'),
            'transfer_sent_date' => $this->dateRangeFilter($filters, 'transfer_sent_date'),
            'desembolso' => $this->dateRangeFilter($filters, 'desembolso'),
            'vencimiento' => $this->dateRangeFilter($filters, 'vencimiento'),
            'operation_number' => trim((string) ($filters['operation_number'] ?? '')) ?: null,
            'credit_note_request_date' => $this->dateRangeFilter($filters, 'credit_note_request_date'),
            'policy_number' => trim((string) ($filters['policy_number'] ?? '')) ?: null,
            'credit_note_number' => trim((string) ($filters['credit_note_number'] ?? '')) ?: null,
            'company_issue_date' => $this->dateRangeFilter($filters, 'company_issue_date'),
            'company_premium' => trim((string) ($filters['company_premium'] ?? '')) ?: null,
            'client_name' => trim((string) ($filters['client_name'] ?? '')) ?: null,
            'identification' => trim((string) ($filters['identification'] ?? '')) ?: null,
            'outstanding_balance' => trim((string) ($filters['outstanding_balance'] ?? '')) ?: null,
            'settled_amount' => trim((string) ($filters['settled_amount'] ?? '')) ?: null,
            'commission_percentage' => trim((string) ($filters['commission_percentage'] ?? '')) ?: null,
            'calculated_commission' => trim((string) ($filters['calculated_commission'] ?? '')) ?: null,
            'sort_by' => $sortBy,
            'sort_direction' => $sortDirection,
            'per_page' => $perPage,
        ];
    }

    public function query(array $filters): Builder
    {
        $latestCompanyNoteByTicket = DB::table('nc_compania')
            ->selectRaw('MAX(id) as id, ticket')
            ->whereNotNull('ticket')
            ->groupBy('ticket');

        $commissionPercentageSql = "
            (
                select dpc.commission_percentage
                from desgravamen_policy_commission dpc
                where dpc.rate = truncate(dfh.tasa_seguro, 3)
                  and dpc.start_date <= dfh.desembolso
                  and (dpc.end_date is null or dpc.end_date >= dfh.desembolso)
                order by dpc.start_date desc
                limit 1
            )
        ";

        $commissionPolicyNumberSql = "
            (
                select dpc.policy_number
                from desgravamen_policy_commission dpc
                where dpc.rate = truncate(dfh.tasa_seguro, 3)
                  and dpc.start_date <= dfh.desembolso
                  and (dpc.end_date is null or dpc.end_date >= dfh.desembolso)
                order by dpc.start_date desc
                limit 1
            )
        ";

        $query = DB::table('refund_requests as rr')
            ->leftJoin('desgravamen_feed_headers as dfh', 'dfh.id', '=', 'rr.credit_id')
            ->leftJoin('proveedores as p', 'p.id', '=', 'rr.insurer_id')
            ->leftJoinSub($latestCompanyNoteByTicket, 'nc_latest', function ($join) {
                $join->on('nc_latest.ticket', '=', 'rr.ticket_id');
            })
            ->leftJoin('nc_compania as nc', 'nc.id', '=', 'nc_latest.id')
           // ->whereNotNull('rr.credit_id')
            ->select(
                'rr.id',
                'rr.ticket_id',
                'rr.request_date_ba_gs',
                'rr.operation_number',
                'rr.credit_note_request_date',
                'rr.credit_note_number',
                'rr.client_name',
                'rr.identification',
                'rr.outstanding_balance',
                'rr.settled_amount',
                'rr.transfer_sent_date',
                'rr.refund_status',
                'rr.insurer_id',
                'p.name as insurer_name',
                'dfh.desembolso',
                'dfh.vencimiento',
                DB::raw('truncate(dfh.tasa_seguro, 3) as tasa_seguro'),
                'dfh.seguro',
                'nc.poliza as company_policy_number',
                'nc.prima as company_premium',
                'nc.fecha_emision as company_issue_date',
                DB::raw("$commissionPercentageSql as commission_percentage"),
                DB::raw("$commissionPolicyNumberSql as policy_number")
            );

        if ($filters['refund_status']) {
            $query->whereIn('rr.refund_status', $filters['refund_status']);
        }

        if ($filters['insurer_id']) {
            $query->whereIn('rr.insurer_id', $filters['insurer_id']);
        }

        if ($filters['search']) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('rr.identification', 'like', "%{$search}%")
                    ->orWhere('rr.operation_number', 'like', "%{$search}%")
                    ->orWhere('rr.client_name', 'like', "%{$search}%");
            });
        }

        $this->applyColumnFilters($query, $filters, $commissionPercentageSql, $commissionPolicyNumberSql);

        [$sortColumn, $sortRaw] = $this->sortableColumns()[$filters['sort_by']];
        if ($sortRaw) {
            $query->orderByRaw($sortRaw.' '.$filters['sort_direction']);
        } else {
            $query->orderBy($sortColumn, $filters['sort_direction']);
        }

        if ($filters['sort_by'] !== 'id') {
            $query->orderByDesc('rr.id');
        }

        return $query;
    }

    public function insurers(): Collection
    {
        return DB::table('refund_requests as rr')
            ->join('proveedores as p', 'p.id', '=', 'rr.insurer_id')
            ->whereNotNull('rr.insurer_id')
            ->select('p.id', 'p.name')
            ->distinct()
            ->orderBy('p.name')
            ->get();
    }

    public function items(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $paginator = $this->query($filters)->paginate($filters['per_page'])->withQueryString();
        $paginator->setCollection($paginator->getCollection()->map(fn ($item) => $this->addCommissionValues($item)));
        return $paginator;
    }

    public function stats(array $filters): array
    {
        $stats = $this->query($filters)
            ->reorder()
            ->select([])
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(rr.outstanding_balance), 0) as netPremium, COALESCE(SUM(rr.settled_amount), 0) as totalPremium')
            ->selectRaw('COALESCE(SUM(ROUND(COALESCE(rr.outstanding_balance, 0) * (COALESCE(('.$this->commissionPercentageSql().'), 0) / 100), 2)), 0) as calculatedCommission')
            ->selectRaw('COALESCE(SUM(CASE WHEN ('.$this->commissionPercentageSql().') IS NULL THEN 1 ELSE 0 END), 0) as missingCommissionCount')
            ->first();

        return [
            'count' => (int) $stats->count,
            'netPremium' => round((float) $stats->netPremium, 2),
            'totalPremium' => round((float) $stats->totalPremium, 2),
            'calculatedCommission' => round((float) $stats->calculatedCommission, 2),
            'missingCommissionCount' => (int) $stats->missingCommissionCount,
        ];
    }

    public function allItems(array $filters): Collection
    {
        return $this->query($filters)->get()->map(fn ($item) => $this->addCommissionValues($item));
    }

    private function addCommissionValues(object $item): object
    {
        $item->calculated_commission = round((float) $item->outstanding_balance * ((float) ($item->commission_percentage ?? 0) / 100), 2);
        $item->has_commission_rate = $item->commission_percentage !== null;
        return $item;
    }

    private function commissionPercentageSql(): string
    {
        return '(select dpc.commission_percentage from desgravamen_policy_commission dpc where dpc.rate = truncate(dfh.tasa_seguro, 3) and dpc.start_date <= dfh.desembolso and (dpc.end_date is null or dpc.end_date >= dfh.desembolso) order by dpc.start_date desc limit 1)';
    }

    private function sortableColumns(): array
    {
        return [
            'id' => ['rr.id', null],
            'request_date_ba_gs' => ['rr.request_date_ba_gs', null],
            'insurer_id' => ['p.name', null],
            'transfer_sent_date' => ['rr.transfer_sent_date', null],
            'desembolso' => ['dfh.desembolso', null],
            'vencimiento' => ['dfh.vencimiento', null],
            'operation_number' => ['rr.operation_number', null],
            'credit_note_request_date' => ['rr.credit_note_request_date', null],
            'policy_number' => [null, 'COALESCE(nc.poliza, '.$this->policyNumberSql().')'],
            'credit_note_number' => ['rr.credit_note_number', null],
            'company_issue_date' => ['nc.fecha_emision', null],
            'company_premium' => ['nc.prima', null],
            'client_name' => ['rr.client_name', null],
            'identification' => ['rr.identification', null],
            'outstanding_balance' => ['rr.outstanding_balance', null],
            'settled_amount' => ['rr.settled_amount', null],
            'commission_percentage' => [null, $this->commissionPercentageSql()],
            'calculated_commission' => [null, 'ROUND(COALESCE(rr.outstanding_balance, 0) * (COALESCE('.$this->commissionPercentageSql().', 0) / 100), 2)'],
            'refund_status' => ['rr.refund_status', null],
        ];
    }

    private function policyNumberSql(): string
    {
        return '(select dpc.policy_number from desgravamen_policy_commission dpc where dpc.rate = truncate(dfh.tasa_seguro, 3) and dpc.start_date <= dfh.desembolso and (dpc.end_date is null or dpc.end_date >= dfh.desembolso) order by dpc.start_date desc limit 1)';
    }

    private function applyColumnFilters(Builder $query, array $filters, string $commissionPercentageSql, string $commissionPolicyNumberSql): void
    {
        $textFields = [
            'operation_number' => 'rr.operation_number', 'credit_note_number' => 'rr.credit_note_number',
            'client_name' => 'rr.client_name', 'identification' => 'rr.identification',
        ];
        foreach ($textFields as $key => $column) {
            if ($filters[$key] !== null) $query->where($column, 'like', '%'.$filters[$key].'%');
        }

        $dateFields = [
            'request_date_ba_gs' => 'rr.request_date_ba_gs', 'transfer_sent_date' => 'rr.transfer_sent_date',
            'desembolso' => 'dfh.desembolso', 'vencimiento' => 'dfh.vencimiento',
            'credit_note_request_date' => 'rr.credit_note_request_date', 'company_issue_date' => 'nc.fecha_emision',
        ];
        foreach ($dateFields as $key => $column) {
            $this->applyDateFilter($query, $column, $filters[$key]);
        }

        $numericFields = [
            'company_premium' => 'nc.prima', 'outstanding_balance' => 'rr.outstanding_balance',
            'settled_amount' => 'rr.settled_amount',
        ];
        foreach ($numericFields as $key => $column) {
            if ($filters[$key] !== null && is_numeric($filters[$key])) $query->where($column, $filters[$key]);
        }

        if ($filters['commission_percentage'] !== null && is_numeric($filters['commission_percentage'])) {
            $query->whereRaw('('.$commissionPercentageSql.') = ?', [$filters['commission_percentage']]);
        }
        if ($filters['calculated_commission'] !== null && is_numeric($filters['calculated_commission'])) {
            $query->whereRaw('ROUND(COALESCE(rr.outstanding_balance, 0) * (COALESCE(('.$commissionPercentageSql.'), 0) / 100), 2) = ?', [$filters['calculated_commission']]);
        }
        if ($filters['policy_number'] !== null) {
            $query->whereRaw('COALESCE(nc.poliza, '.$commissionPolicyNumberSql.') like ?', ['%'.$filters['policy_number'].'%']);
        }
    }

    private function applyDateFilter(Builder $query, string $column, mixed $range): void
    {
        if (!$range) return;
        if (is_array($range)) {
            $range = ($range['from'] ?? '').','.($range['to'] ?? '');
        }
        $parts = explode(',', $range, 2);
        if (!empty($parts[0]) && $this->isValidDate($parts[0])) $query->whereDate($column, '>=', $parts[0]);
        if (!empty($parts[1]) && $this->isValidDate($parts[1])) $query->whereDate($column, '<=', $parts[1]);
        if (count($parts) === 1 && $this->isValidDate($parts[0])) $query->whereDate($column, $parts[0]);
    }

    private function dateRangeFilter(array $filters, string $key): ?array
    {
        $from = trim((string) ($filters[$key.'_from'] ?? (is_array($filters[$key] ?? null) ? ($filters[$key]['from'] ?? '') : '')));
        $to = trim((string) ($filters[$key.'_to'] ?? (is_array($filters[$key] ?? null) ? ($filters[$key]['to'] ?? '') : '')));
        $from = $this->validDateOrNull($from) ?? '';
        $to = $this->validDateOrNull($to) ?? '';
        if ($from && $to && $from > $to) [$from, $to] = [$to, $from];
        return ($from || $to) ? ['from' => $from, 'to' => $to] : null;
    }

    private function isValidDate(string $date): bool
    {
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date;
    }

    private function validDateOrNull(mixed $date): ?string
    {
        if (!is_string($date) || !$this->isValidDate($date)) return null;
        return $date;
    }
}
