<?php

namespace App\Services\Nps;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class NpsPromotoriaResultsService
{
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];
    private const EXCLUDED_PROMOTERS = [261, 263];

    public function filters(array $input): array
    {
        $sortBy = (string) ($input['sort_by'] ?? 'created_at');
        if (! array_key_exists($sortBy, $this->sortableColumns())) {
            $sortBy = 'created_at';
        }

        $perPage = (int) ($input['per_page'] ?? 10);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 10;
        }

        return [
            'search' => trim((string) ($input['search'] ?? '')),
            'identification' => trim((string) ($input['identification'] ?? '')),
            'agency_name' => trim((string) ($input['agency_name'] ?? '')),
            'provider_id' => $this->arrayFilter($input['provider_id'] ?? []),
            'created_at' => [
                'from' => $input['created_at_from'] ?? '',
                'to' => $input['created_at_to'] ?? '',
            ],
            'sort_by' => $sortBy,
            'sort_direction' => strtolower((string) ($input['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc',
            'per_page' => $perPage,
        ];
    }

    public function query(array $filters): Builder
    {
        $query = DB::table('question_attempts as qa')
            ->join('users as u', 'u.id', '=', 'qa.promoter_id')
            ->join('proveedores as p', 'p.id', '=', 'u.proveedor_id')
            ->leftJoin('agencies as a', function ($join) {
                $join->on('a.id', '=', DB::raw("JSON_UNQUOTE(JSON_EXTRACT(qa.metadata, '$.agency_id'))"));
            })
            ->leftJoin('question_responses as qr', 'qr.question_attempt_id', '=', 'qa.id')
            ->leftJoin('questions as q', 'q.id', '=', 'qr.question_id')
            ->whereNotNull('qa.promoter_id')
            ->whereNotNull('qa.metadata')
            ->whereNotIn('qa.promoter_id', self::EXCLUDED_PROMOTERS)
            ->select([
                'qa.question_type_id',
                'qa.id as nps_id',
                'p.id as provider_id',
                'p.name as provider_name',
                'qa.promoter_id',
                'u.name as promoter_name',
                'u.identificacion',
                'a.name as agency_name',
                'qa.created_at',
                'q.id as question_id',
                'q.text as question_text',
                'qr.answer',
            ]);

        return $this->applyFilters($query, $filters)
            ->orderBy($this->sortableColumns()[$filters['sort_by']], $filters['sort_direction'])
            ->orderBy('qa.id', 'desc');
    }

    public function paginated(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate($filters['per_page'])->withQueryString();
    }

    public function allItems(array $filters)
    {
        return $this->query($filters)->get();
    }

    public function providers()
    {
        return DB::table('proveedores as p')
            ->join('users as u', 'u.proveedor_id', '=', 'p.id')
            ->join('question_attempts as qa', 'qa.promoter_id', '=', 'u.id')
            ->whereNotNull('qa.metadata')
            ->whereNotIn('qa.promoter_id', self::EXCLUDED_PROMOTERS)
            ->select('p.id', 'p.name')
            ->distinct()
            ->orderBy('p.name')
            ->get();
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        if ($filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function (Builder $query) use ($search) {
                $query->where('p.name', 'like', $search)
                    ->orWhere('u.name', 'like', $search)
                    ->orWhere('u.identificacion', 'like', $search)
                    ->orWhere('a.name', 'like', $search)
                    ->orWhere('qa.id', 'like', $search)
                    ->orWhere('q.text', 'like', $search)
                    ->orWhere('qr.answer', 'like', $search);
            });
        }

        if ($filters['provider_id'] !== []) {
            $query->whereIn('p.id', $filters['provider_id']);
        }

        if ($filters['identification'] !== '') {
            $query->where('u.identificacion', 'like', '%'.$filters['identification'].'%');
        }

        if ($filters['agency_name'] !== '') {
            $query->where('a.name', 'like', '%'.$filters['agency_name'].'%');
        }

        if ($filters['created_at']['from'] !== '') {
            $query->where('qa.created_at', '>=', $filters['created_at']['from'].' 00:00:00');
        }

        if ($filters['created_at']['to'] !== '') {
            $query->where('qa.created_at', '<=', $filters['created_at']['to'].' 23:59:59');
        }

        return $query;
    }

    private function sortableColumns(): array
    {
        return [
            'created_at' => 'qa.created_at',
            'provider_name' => 'p.name',
            'promoter_name' => 'u.name',
            'identification' => 'u.identificacion',
            'agency_name' => 'a.name',
            'nps_id' => 'qa.id',
            'question_text' => 'q.text',
            'answer' => 'qr.answer',
        ];
    }

    private function arrayFilter(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(array_map('intval', $values), fn ($value) => $value > 0)));
    }
}
