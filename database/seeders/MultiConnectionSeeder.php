<?php

namespace Database\Seeders;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

abstract class MultiConnectionSeeder extends Seeder
{
    protected function connectionName(): string
    {
        return config('database.default');
    }

    protected function table(string $table): Builder
    {
        return $this->tableOn($this->connectionName(), $table);
    }

    protected function tableOn(string $connectionName, string $table): Builder
    {
        return DB::connection($connectionName)->table($table);
    }
}
