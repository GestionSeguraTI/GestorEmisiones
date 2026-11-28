<?php

namespace App\Services;

use App\Models\Proveedor;
use Illuminate\Support\Collection;

class InsurerService
{
    public function all(): Collection
    {
        return Proveedor::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function promotoria(): Collection
    {
        $ids = collect(config('promotoria.insurers', []))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values();

        $query = Proveedor::query()
            ->orderBy('name');

        if ($ids->isNotEmpty()) {
            $query->whereIn('id', $ids);
        }

        return $query->get(['id', 'name']);
    }

    public function promotoriaIds(): array
    {
        return collect(config('promotoria.insurers', []))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}
