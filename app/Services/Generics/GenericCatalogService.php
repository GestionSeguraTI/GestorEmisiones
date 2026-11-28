<?php

namespace App\Services\Generics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class GenericCatalogService
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<int, string>  $fields
     * @param  array<string, mixed>  $filters
     */
    public function options(
        string $modelClass,
        array $fields = ['id', 'description'],
        array $filters = [],
        string $orderBy = 'description',
        ?string $connectionName = null,
    ): Collection {
        if (! is_subclass_of($modelClass, Model::class)) {
            throw new InvalidArgumentException(
                "La clase [{$modelClass}] no es un modelo Eloquent válido."
            );
        }

        $query = ($connectionName ? $modelClass::on($connectionName) : $modelClass::query())
            ->select($fields)
            ->where('status', true);

        foreach ($filters as $field => $value) {
            if ($value !== null && $value !== '') {
                $query->where($field, $value);
            }
        }

        return $query
            ->orderBy($orderBy)
            ->get();
    }
}
