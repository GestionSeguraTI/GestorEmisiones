<?php

namespace App\Http\Controllers;

use App\Services\SmartSelect\SmartSelectModelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class SmartSelectController extends Controller
{
    public function __construct(private readonly SmartSelectModelService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'model' => ['required', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:150'],
            'value' => ['nullable', 'string', 'max:255'],
            'edit' => ['nullable', 'boolean'],
            'fields' => ['nullable', 'string', 'max:4000'],
        ]);

        $model = $request->query('model');
        $fields = $this->arrayInput($request->query('fields'));
        $descriptor = $this->service->describe($model, $fields);
        $this->service->authorizeRead($model, $request->user());
        $canUpdate = $this->service->canUpdate($model, $request->user());
        $descriptor['can_create'] = $descriptor['can_create']
            && $this->service->canCreate($model, $request->user());
        $descriptor['can_update'] = $canUpdate;

        if ($request->boolean('edit') && $canUpdate && $request->filled('value')) {
            $fields['edit'] = true;
        }

        $data = $this->service->search(
            $model,
            $fields,
            $request->query('search'),
            $request->query('value')
        );

        return response()->json([
            'data' => $data,
            'meta' => Arr::only($descriptor, ['can_create', 'can_update', 'create_fields', 'limit']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'model' => ['required', 'string', 'max:255'],
            'attributes' => ['required', 'array', 'max:50'],
            'fields' => ['nullable', 'string', 'max:4000'],
        ]);

        $model = $request->input('model');
        $fields = $this->arrayInput($request->input('fields'));
        $attributes = $request->input('attributes');

        if (! is_array($attributes)) {
            throw ValidationException::withMessages([
                'attributes' => ['Los atributos del registro deben enviarse como objeto.'],
            ]);
        }

        $record = $this->service->create($model, $fields, $attributes, $request->user());

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request): JsonResponse
    {
        if (is_int($request->input('value'))) {
            $request->merge(['value' => (string) $request->input('value')]);
        }

        $request->validate([
            'model' => ['required', 'string', 'max:255'],
            'value' => ['required', 'string', 'max:255'],
            'attributes' => ['required', 'array', 'max:50'],
            'fields' => ['nullable', 'string', 'max:4000'],
        ]);

        $model = $request->input('model');
        $fields = $this->arrayInput($request->input('fields'));
        $attributes = $request->input('attributes');

        $record = $this->service->update(
            $model,
            $fields,
            $request->input('value'),
            $attributes,
            $request->user()
        );

        return response()->json(['data' => $record]);
    }

    private function arrayInput(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'fields' => ['La configuración de campos no tiene un formato válido.'],
            ]);
        }

        return $decoded;
    }
}
