<?php

namespace App\Services\SmartSelect;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;

class SmartSelectModelService
{
    private array $modelCache = [];

    private array $metadataCache = [];

    private const HIDDEN_FIELD_PATTERNS = [
        'password',
        'secret',
        'token',
        'api_key',
        'remember_token',
    ];

    public function describe(string $key, array $preferences = []): array
    {
        [$model] = $this->resolveModel($key);
        $metadata = $this->inspect($model);
        $eligible = $metadata['eligible_fields'];

        $searchFields = $this->requestedFields(
            $preferences['search'] ?? null,
            $eligible,
            $metadata['search_fields'],
            'search'
        );

        $primary = $this->requestedField(
            $preferences['primary'] ?? null,
            $eligible,
            $metadata['primary_field'],
            'primary'
        );

        $secondary = $this->requestedField(
            $preferences['secondary'] ?? null,
            $eligible,
            $metadata['secondary_field'],
            'secondary'
        );

        $exposeFields = $this->requestedFields(
            $preferences['emit'] ?? null,
            array_values(array_unique(array_merge([$model->getKeyName()], $eligible))),
            array_values(array_unique(array_filter([
                $model->getKeyName(),
                $primary,
                $secondary,
            ]))),
            'emit'
        );

        $createFields = $this->createFields($model, $metadata, $preferences['create'] ?? null);
        $createFieldNames = array_column($createFields, 'name');
        $canCreate = count($createFields) > 0
            && array_diff($metadata['required_fields'], $createFieldNames) === [];

        return [
            'model' => $key,
            'value_field' => $model->getKeyName(),
            'search_fields' => $searchFields,
            'primary_field' => $primary,
            'secondary_field' => $secondary,
            'emit_fields' => $exposeFields,
            'filter_fields' => $eligible,
            'create_fields' => $createFields,
            'can_create' => $canCreate,
            'limit' => $this->limit($preferences['limit'] ?? null),
            'model_class' => $model::class,
            'table' => $model->getTable(),
        ];
    }

    public function search(string $key, array $preferences, ?string $search, mixed $value = null): array
    {
        $descriptor = $this->describe($key, $preferences);
        $class = $descriptor['model_class'];
        $query = $class::query();
        $selectedFields = array_values(array_unique(array_merge(
            [$descriptor['value_field'], $descriptor['primary_field'], $descriptor['secondary_field']],
            $descriptor['search_fields'],
            $descriptor['emit_fields'],
            ($preferences['edit'] ?? false) && $value !== null && $value !== ''
                ? array_column($descriptor['create_fields'], 'name')
                : []
        )));
        $query->select(array_filter($selectedFields));

        $this->applyFilters($query, $preferences['filters'] ?? [], $descriptor);

        if ($value !== null && $value !== '') {
            $query->where($descriptor['value_field'], $value);
        } elseif ($search !== null && trim($search) !== '') {
            $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));
            $query->where(function ($builder) use ($descriptor, $term) {
                foreach ($descriptor['search_fields'] as $index => $field) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $builder->{$method}($field, 'like', "%{$term}%");
                }
            });
        }

        $orderBy = $descriptor['primary_field'] ?: $descriptor['value_field'];

        return $query
            ->orderBy($orderBy)
            ->limit($descriptor['limit'])
            ->get()
            ->map(fn (Model $record) => $this->present(
                $record,
                $descriptor,
                (bool) ($preferences['edit'] ?? false) && $value !== null && $value !== ''
            ))
            ->values()
            ->all();
    }

    public function create(string $key, array $preferences, array $attributes, ?object $user): array
    {
        $descriptor = $this->describe($key, $preferences);
        [$model] = $this->resolveModel($key);

        abort_unless($descriptor['can_create'], 403, 'La creación no está habilitada para este modelo.');
        $this->authorizeCreate($key, $user);

        $allowed = array_column($descriptor['create_fields'], 'name');
        $unknown = array_diff(array_keys($attributes), $allowed);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'attributes' => ['La solicitud contiene campos no permitidos.'],
            ]);
        }

        $rules = $this->creationRules($model, $descriptor, $attributes);
        $validated = Validator::make(['attributes' => $attributes], [
            'attributes' => ['required', 'array'],
            ...collect($rules)->mapWithKeys(fn (array $fieldRules, string $field) => [
                "attributes.{$field}" => $fieldRules,
            ])->all(),
        ])->validate()['attributes'];

        $record = new ($descriptor['model_class']);
        $notFillable = array_filter(array_keys($validated), fn (string $field) => ! $record->isFillable($field));

        if ($notFillable !== []) {
            throw ValidationException::withMessages([
                'attributes' => ['El modelo no permite asignar uno o más campos solicitados.'],
            ]);
        }

        $record->fill($validated);

        try {
            $record->save();
        } catch (Throwable $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                throw ValidationException::withMessages([
                    'attributes' => ['El registro entra en conflicto con una restricción única existente.'],
                ]);
            }

            throw $exception;
        }

        return $this->present($record->refresh(), $descriptor);
    }

    public function update(string $key, array $preferences, mixed $value, array $attributes, ?object $user): array
    {
        $descriptor = $this->describe($key, $preferences);
        [$model] = $this->resolveModel($key);
        $record = $model->newQuery()->whereKey($value)->firstOrFail();

        abort_unless($this->canUpdate($key, $user), 403, 'No tienes permiso para editar este registro.');

        $allowed = array_column($descriptor['create_fields'], 'name');
        if (array_diff(array_keys($attributes), $allowed) !== []) {
            throw ValidationException::withMessages([
                'attributes' => ['La solicitud contiene campos no permitidos.'],
            ]);
        }

        $rules = $this->creationRules($model, $descriptor, $attributes, $record);
        $validated = Validator::make(['attributes' => $attributes], [
            'attributes' => ['required', 'array'],
            ...collect($rules)->mapWithKeys(fn (array $fieldRules, string $field) => [
                "attributes.{$field}" => $fieldRules,
            ])->all(),
        ])->validate()['attributes'];

        $notFillable = array_filter(array_keys($validated), fn (string $field) => ! $record->isFillable($field));
        if ($notFillable !== []) {
            throw ValidationException::withMessages([
                'attributes' => ['El modelo no permite actualizar uno o más campos solicitados.'],
            ]);
        }

        $record->fill($validated);

        try {
            $record->save();
        } catch (Throwable $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                throw ValidationException::withMessages([
                    'attributes' => ['El registro entra en conflicto con una restricción única existente.'],
                ]);
            }

            throw $exception;
        }

        return $this->present($record->refresh(), $descriptor, true);
    }

    public function authorizeRead(string $key, ?object $user): void
    {
        abort_unless($user, 401);
        $this->resolveModel($key);
    }

    public function canCreate(string $key, ?object $user): bool
    {
        return $user !== null;
    }

    public function canUpdate(string $key, ?object $user): bool
    {
        return $user !== null;
    }

    private function resolveModel(string $key): array
    {
        if (isset($this->modelCache[$key])) {
            return $this->modelCache[$key];
        }

        $class = ltrim($key, '\\');

        if (! str_starts_with($class, 'App\\Models\\') || ! class_exists($class)) {
            abort(404, 'Modelo Eloquent no válido para SmartSelect.');
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
            abort(404, 'Modelo Eloquent no válido para SmartSelect.');
        }

        /** @var Model $model */
        $model = $reflection->newInstance();

        if (! Schema::connection($model->getConnectionName())->hasTable($model->getTable())) {
            throw new InvalidArgumentException('La tabla del modelo configurado no existe.');
        }

        return $this->modelCache[$key] = [$model, []];
    }

    private function inspect(Model $model): array
    {
        if (isset($this->metadataCache[$model::class])) {
            return $this->metadataCache[$model::class];
        }

        $schema = Schema::connection($model->getConnectionName());
        $columns = collect($schema->getColumns($model->getTable()))->keyBy('name');
        $hidden = $model->getHidden();
        $timestamps = array_filter([
            $model->usesTimestamps() ? $model->getCreatedAtColumn() : null,
            $model->usesTimestamps() ? $model->getUpdatedAtColumn() : null,
            method_exists($model, 'getDeletedAtColumn') ? $model->getDeletedAtColumn() : null,
        ]);
        $excluded = array_unique(array_merge([$model->getKeyName()], $timestamps, $hidden));
        $eligible = $columns->keys()
            ->reject(fn (string $field) => in_array($field, $excluded, true) || $this->isSensitiveField($field))
            ->values()
            ->all();

        $textFields = collect($eligible)
            ->filter(fn (string $field) => $this->isTextColumn($columns->get($field)))
            ->values()
            ->all();

        $writable = collect($eligible)
            ->filter(fn (string $field) => $model->isFillable($field))
            ->values()
            ->all();

        $primary = $this->firstMatching($textFields, ['name', 'nombre', 'title', 'titulo', 'description', 'descripcion', 'label']);
        $secondary = $this->firstMatching($textFields, ['email', 'correo', 'cedula', 'identification', 'identificacion', 'phone', 'telefono']);
        $primary ??= $textFields[0] ?? null;
        $secondary ??= collect($textFields)->first(fn (string $field) => $field !== $primary);

        return $this->metadataCache[$model::class] = [
            'columns' => $columns,
            'eligible_fields' => $eligible,
            'search_fields' => $textFields,
            'writable_fields' => $writable,
            'required_fields' => $columns
                ->filter(fn (array $column) => ! (bool) ($column['nullable'] ?? false)
                    && ($column['default'] ?? null) === null
                    && ! (bool) ($column['auto_increment'] ?? false)
                    && $column['name'] !== $model->getKeyName())
                ->keys()
                ->values()
                ->all(),
            'primary_field' => $primary,
            'secondary_field' => $secondary,
            'foreign_keys' => $schema->getForeignKeys($model->getTable()),
            'indexes' => $schema->getIndexes($model->getTable()),
        ];
    }

    private function createFields(Model $model, array $metadata, mixed $requested): array
    {
        $requestedNames = is_array($requested) && $requested !== []
            ? collect($requested)->map(fn ($field) => is_array($field) ? ($field['name'] ?? null) : $field)->all()
            : $metadata['writable_fields'];
        $fields = $this->requestedFields($requestedNames, $metadata['writable_fields'], $metadata['writable_fields'], 'create');
        $requestedByName = collect(is_array($requested) ? $requested : [])
            ->filter(fn ($field) => is_array($field) && isset($field['name']))
            ->keyBy('name');

        $descriptors = [];

        foreach ($fields as $field) {
            $column = $metadata['columns']->get($field);
            if (! $column) {
                continue;
            }

            $descriptor = [
                'name' => $field,
                'label' => $this->humanize($field),
                'type' => $this->inputType($column, $field, $model),
                'required' => ! (bool) ($column['nullable'] ?? false)
                    && ($column['default'] ?? null) === null
                    && ! (bool) ($column['auto_increment'] ?? false),
                'nullable' => (bool) ($column['nullable'] ?? false),
                'max_length' => $this->columnLength((string) ($column['type'] ?? '')),
                'options' => [],
            ];

            $foreignKey = collect($metadata['foreign_keys'])->first(
                fn (array $foreignKey) => in_array($field, $foreignKey['columns'] ?? [], true)
            );

            if ($foreignKey) {
                $descriptor['type'] = 'select';
                $descriptor['options'] = $this->foreignKeyOptions($model, $foreignKey);
            }

            $preference = $requestedByName->get($field, []);
            if (is_array($preference)) {
                if (isset($preference['label']) && is_string($preference['label'])) {
                    $descriptor['label'] = $preference['label'];
                }
                if (in_array($preference['type'] ?? null, ['text', 'email', 'number', 'date', 'checkbox'], true)) {
                    $descriptor['type'] = $preference['type'];
                }
            }

            $descriptors[] = $descriptor;
        }

        return $descriptors;
    }

    private function foreignKeyOptions(Model $model, array $foreignKey): array
    {
        $table = $foreignKey['foreign_table'] ?? null;
        $valueField = $foreignKey['foreign_columns'][0] ?? 'id';

        if (! is_string($table)) {
            return [];
        }

        $relatedClass = 'App\\Models\\'.Str::studly(Str::singular($table));
        if (! class_exists($relatedClass) || ! is_subclass_of($relatedClass, Model::class)) {
            return [];
        }

        $related = new $relatedClass();
        if (! Schema::connection($related->getConnectionName())->hasTable($related->getTable())) {
            return [];
        }

        $columns = collect(Schema::connection($related->getConnectionName())->getColumns($related->getTable()))
            ->keyBy('name');
        if (! $columns->has($valueField)) {
            return [];
        }

        $textFields = $columns
            ->filter(fn (array $column) => $this->isTextColumn($column))
            ->keys()
            ->all();
        $labelField = $this->firstMatching($textFields, ['name', 'nombre', 'description', 'descripcion', 'title', 'titulo', 'label'])
            ?? ($textFields[0] ?? null);

        if (! $labelField) {
            return [];
        }

        $secondaryField = $this->firstMatching($textFields, ['bank_code', 'code', 'codigo']);
        $selectFields = array_values(array_unique(array_filter([$valueField, $labelField, $secondaryField])));

        return $relatedClass::query()
            ->select($selectFields)
            ->orderBy($labelField)
            ->limit(100)
            ->get()
            ->map(function (Model $record) use ($valueField, $labelField, $secondaryField): array {
                $label = (string) $record->getAttribute($labelField);
                if ($secondaryField && $record->getAttribute($secondaryField)) {
                    $label .= ' · '.(string) $record->getAttribute($secondaryField);
                }

                return [
                    'value' => $record->getAttribute($valueField),
                    'label' => $label,
                ];
            })
            ->all();
    }

    private function creationRules(Model $model, array $descriptor, array $attributes, ?Model $ignore = null): array
    {
        $metadata = $this->inspect($model);
        $rules = [];

        foreach ($descriptor['create_fields'] as $fieldDescriptor) {
            $field = $fieldDescriptor['name'];
            $column = $metadata['columns']->get($field);
            $rules[$field] = [$fieldDescriptor['required'] ? 'required' : 'nullable'];

            if ($column) {
                $typeName = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
                $type = strtolower((string) ($column['type'] ?? ''));
                $size = $this->columnLength($type);

                if (str_contains($typeName, 'bool') || preg_match('/tinyint\s*\(1\)/', $type)) {
                    $rules[$field][] = 'boolean';
                } elseif (str_contains($typeName, 'int')) {
                    $rules[$field][] = 'integer';
                } elseif (preg_match('/decimal|numeric|float|double|real/', $typeName)) {
                    $rules[$field][] = 'numeric';
                } elseif (preg_match('/date|time/', $typeName)) {
                    $rules[$field][] = 'date';
                } elseif (str_contains($typeName, 'json')) {
                    $rules[$field][] = 'array';
                } else {
                    $rules[$field][] = 'string';
                    if ($size) {
                        $rules[$field][] = "max:{$size}";
                    }
                }

                if (preg_match('/(^|_)(email|correo)($|_)/i', $field)) {
                    $rules[$field][] = 'email';
                    $rules[$field][] = 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/';
                }

                foreach ($metadata['foreign_keys'] as $foreignKey) {
                    if (($foreignKey['columns'][0] ?? null) === $field) {
                        $rules[$field][] = Rule::exists(
                            $this->qualifiedTable($model, $foreignKey['foreign_table']),
                            $foreignKey['foreign_columns'][0] ?? 'id'
                        );
                    }
                }

                foreach ($metadata['indexes'] as $index) {
                    $indexColumns = $index['columns'] ?? [];
                    if (($index['unique'] ?? false) && count($indexColumns) === 1 && $indexColumns[0] === $field) {
                        $unique = Rule::unique($this->qualifiedTable($model, $model->getTable()), $field);
                        if ($ignore) {
                            $unique->ignore($ignore->getKey(), $model->getKeyName());
                        }
                        $rules[$field][] = $unique;
                    }
                }
            }
        }

        foreach ($metadata['writable_fields'] as $field) {
            $column = $metadata['columns']->get($field);
            if ($column && ! (bool) ($column['nullable'] ?? false)
                && ($column['default'] ?? null) === null
                && ! (bool) ($column['auto_increment'] ?? false)
                && ! array_key_exists($field, $attributes)) {
                throw ValidationException::withMessages([
                    "attributes.{$field}" => ["El campo {$this->humanize($field)} es requerido para crear el registro."],
                ]);
            }
        }

        return $rules;
    }

    private function present(Model $record, array $descriptor, bool $includeEditable = false): array
    {
        $recordData = [];
        foreach ($descriptor['emit_fields'] as $field) {
            $recordData[$field] = $record->getAttribute($field);
        }

        $primary = $descriptor['primary_field'];
        $secondary = $descriptor['secondary_field'];

        $option = [
            'value' => $record->getAttribute($descriptor['value_field']),
            'display' => [
                'primary' => $primary ? (string) $record->getAttribute($primary) : (string) $record->getKey(),
                'secondary' => $secondary ? (string) ($record->getAttribute($secondary) ?? '') : null,
            ],
            'record' => $recordData,
        ];

        if ($includeEditable) {
            $option['editable'] = collect($descriptor['create_fields'])
                ->mapWithKeys(fn (array $field) => [
                    $field['name'] => $record->getAttribute($field['name']),
                ])
                ->all();
        }

        return $option;
    }

    private function applyFilters(EloquentBuilder $query, mixed $filters, array $descriptor): void
    {
        if (! is_array($filters)) {
            return;
        }

        $allowed = $descriptor['filter_fields'];
        foreach ($filters as $field => $value) {
            if (in_array($field, $allowed, true) && is_scalar($value) && $value !== '') {
                $query->where($field, $value);
            }
        }
    }

    private function authorizeCreate(string $key, ?object $user): void
    {
        abort_unless($user, 401);
        abort_unless($this->canCreate($key, $user), 403, 'No tienes permiso para crear este registro.');
    }

    private function requestedFields(mixed $requested, array $allowed, array $fallback, string $key): array
    {
        if ($requested === null || $requested === []) {
            return array_values(array_intersect($fallback, $allowed));
        }

        if (! is_array($requested)) {
            throw ValidationException::withMessages(["fields.{$key}" => ['La lista de campos no es válida.']]);
        }

        if (count($requested) > 50 || count(array_filter($requested, fn ($field) => ! is_string($field))) > 0) {
            throw ValidationException::withMessages(["fields.{$key}" => ['La lista de campos no es válida.']]);
        }

        $requested = array_values(array_unique($requested));
        $invalid = array_diff($requested, $allowed);
        if ($invalid !== []) {
            throw ValidationException::withMessages(["fields.{$key}" => ['Uno o más campos no están permitidos.']]);
        }

        return $requested;
    }

    private function requestedField(mixed $requested, array $allowed, ?string $fallback, string $key): ?string
    {
        if ($requested === false) {
            return null;
        }

        if ($requested === null || $requested === '') {
            return $fallback;
        }

        if (! is_string($requested) || ! in_array($requested, $allowed, true)) {
            throw ValidationException::withMessages(["fields.{$key}" => ['El campo solicitado no está permitido.']]);
        }

        return $requested;
    }

    private function isTextColumn(array $column): bool
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        return (bool) preg_match('/char|text|enum|set/', $type);
    }

    private function inputType(array $column, string $field, Model $model): string
    {
        $cast = strtolower((string) ($model->getCasts()[$field] ?? ''));
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        $rawType = strtolower((string) ($column['type'] ?? ''));

        if (str_contains($field, 'email') || str_contains($field, 'correo')) {
            return 'email';
        }
        if (str_contains($cast, 'bool') || str_contains($type, 'bool') || preg_match('/tinyint\s*\(1\)/', $rawType)) {
            return 'checkbox';
        }
        if (preg_match('/int|decimal|numeric|float|double/', $type)) {
            return 'number';
        }
        if (str_contains($type, 'date') || str_contains($cast, 'date')) {
            return 'date';
        }

        return 'text';
    }

    private function firstMatching(array $fields, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            foreach ($fields as $field) {
                if (strtolower($field) === $candidate) {
                    return $field;
                }
            }
        }

        return null;
    }

    private function isSensitiveField(string $field): bool
    {
        $field = strtolower($field);
        foreach (self::HIDDEN_FIELD_PATTERNS as $pattern) {
            if (str_contains($field, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function columnLength(string $type): ?int
    {
        return preg_match('/\((\d+)\)/', $type, $matches) ? (int) $matches[1] : null;
    }

    private function humanize(string $field): string
    {
        return ucfirst(str_replace('_', ' ', $field));
    }

    private function qualifiedTable(Model $model, string $table): string
    {
        $connection = $model->getConnectionName();
        return $connection ? "{$connection}.{$table}" : $table;
    }

    private function limit(mixed $requested): int
    {
        $default = 20;
        $maximum = 50;
        $limit = filter_var($requested, FILTER_VALIDATE_INT);

        return max(1, min($maximum, $limit === false ? $default : $limit));
    }

    private function isUniqueConstraintViolation(Throwable $exception): bool
    {
        return $exception instanceof QueryException
            && in_array($exception->errorInfo[0] ?? null, ['23000', '23505'], true);
    }
}
