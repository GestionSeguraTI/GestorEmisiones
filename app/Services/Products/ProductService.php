<?php

namespace App\Services\Products;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Resolves product catalogs and logical Core references for a selected database. */
class ProductService
{
    public function __construct(private readonly ?string $connectionName = null)
    {
    }

    public function connection(?string $connectionName = null): string
    {
        return $connectionName ?? $this->connectionName ?? config('database.default');
    }

    public function usesPublicReferences(?string $connectionName = null): bool
    {
        $connection = $this->connection($connectionName);

        return config("database.connections.{$connection}.product_master_references", $connection === 'mysql' ? 'public_id' : 'local_id') === 'public_id';
    }

    public function catalogConnection(?string $connectionName = null): string
    {
        return $this->usesPublicReferences($connectionName) ? 'core' : $this->connection($connectionName);
    }

    public function providers(?string $connectionName = null): Collection
    {
        $query = DB::connection($this->catalogConnection($connectionName))->table('proveedores')->orderBy('name');
        $columns = $this->usesPublicReferences($connectionName) ? ['public_id as id', 'name'] : ['id', 'name'];

        return $query->get($columns);
    }

    public function ramos(?string $connectionName = null): Collection
    {
        $catalogConnection = $this->catalogConnection($connectionName);
        $query = DB::connection($catalogConnection)->table('ramos');
        if (Schema::connection($catalogConnection)->hasColumn('ramos', 'is_active')) {
            $query->where('is_active', true);
        }

        $columns = $this->usesPublicReferences($connectionName)
            ? ['public_id as id', 'name', 'slug']
            : ['id', 'name', 'slug'];

        return $query->orderBy('name')->orderBy('id')->get($columns);
    }

    public function referenceExists(string $table, mixed $value, ?string $connectionName = null): bool
    {
        if ($this->usesPublicReferences($connectionName)) {
            return is_string($value)
                && DB::connection('core')->table($table)->where('public_id', $value)->exists();
        }

        return filter_var($value, FILTER_VALIDATE_INT) !== false
            && DB::connection($this->catalogConnection($connectionName))->table($table)->where('id', $value)->exists();
    }

    public function idsMatching(string $table, string $search, ?string $connectionName = null): array
    {
        return DB::connection($this->catalogConnection($connectionName))->table($table)
            ->where('name', 'like', "%{$search}%")
            ->pluck($this->usesPublicReferences($connectionName) ? 'public_id' : 'id')->all();
    }

    public function orderedIds(string $table, ?string $connectionName = null): array
    {
        return DB::connection($this->catalogConnection($connectionName))->table($table)
            ->orderBy('name')->pluck($this->usesPublicReferences($connectionName) ? 'public_id' : 'id')->all();
    }
}
