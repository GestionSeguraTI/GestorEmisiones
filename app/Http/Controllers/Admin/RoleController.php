<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $proveedorId = $request->integer('proveedor_id') ?: null;

        $roles = Role::query()
            ->leftJoin('proveedores', 'proveedores.id', '=', 'roles.proveedor_id')
            ->select('roles.*', 'proveedores.name as proveedor_name')
            ->when($q !== '', fn($qq) => $qq->where('roles.name', 'like', "%{$q}%"))
            ->when($proveedorId, fn($qq) => $qq->where('roles.proveedor_id', $proveedorId))
            ->withCount('permissions')
            ->orderBy('roles.name')
            ->paginate(20)
            ->withQueryString();


        $proveedores = Proveedor::query()->orderBy('name')->get(['id','name']);

        return Inertia::render('Admin/Roles/Index', [
            'filters' => ['q' => $q, 'proveedor_id' => $proveedorId],
            'roles' => $roles,
            'proveedores' => $proveedores,
        ]);
    }

    public function create()
    {
        $proveedores = Proveedor::query()->orderBy('name')->get(['id','name']);

        return Inertia::render('Admin/Roles/Form', [
            'mode' => 'create',
            'role' => [
                'name' => '',
                'proveedor_ids' => [],
                'permissions' => [],
            ],
            'proveedores' => $proveedores,
            'permissions' => $this->permissionsForUi(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required','string','max:255'],
            'proveedor_ids' => ['required','array','min:1'],
            'proveedor_ids.*' => ['integer','exists:proveedores,id'],
            'permissions' => ['array'],
            'permissions.*' => ['string','exists:permissions,name'],
        ]);

        $permissions = $data['permissions'] ?? [];

        foreach ($data['proveedor_ids'] as $provId) {
            $role = Role::firstOrCreate(
                ['name' => $data['name'], 'guard_name' => 'web', 'proveedor_id' => $provId],
                ['name' => $data['name'], 'guard_name' => 'web', 'proveedor_id' => $provId]
            );

            $role->syncPermissions($permissions);
        }

        return redirect()->route('admin.roles.index')->with('success', 'Rol creado para los proveedores seleccionados.');
    }


    public function edit(Role $role)
    {
        $proveedores = Proveedor::query()->orderBy('name')->get(['id','name']);

        return Inertia::render('Admin/Roles/Form', [
            'mode' => 'edit',
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                // 🔥 ahora array
                'proveedor_ids' => $role->proveedor_id ? [$role->proveedor_id] : [],
                'permissions' => $role->permissions()->pluck('name'),
            ],
            'proveedores' => $proveedores,
            'permissions' => $this->permissionsForUi(),
        ]);
    }


    public function update(Request $request, Role $role)
    {
        $data = $request->validate([
            'name' => ['required','string','max:255'],
            'proveedor_ids' => ['required','array','min:1'],
            'proveedor_ids.*' => ['integer','exists:proveedores,id'],
            'permissions' => ['array'],
            'permissions.*' => ['string','exists:permissions,name'],
        ]);

        $permissions = $data['permissions'] ?? [];
        $name = $data['name'];
        $selectedProvIds = array_values(array_unique($data['proveedor_ids']));

        // 1) Asegurar que el rol actual quede con el primer proveedor seleccionado
        $primaryProvId = $selectedProvIds[0];
        $role->update([
            'name' => $name,
            'proveedor_id' => $primaryProvId,
        ]);
        $role->syncPermissions($permissions);

        // 2) Para el resto de proveedores: crear/actualizar clones con mismos permisos
        foreach (array_slice($selectedProvIds, 1) as $provId) {
            $clone = Role::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web', 'proveedor_id' => $provId],
                ['name' => $name, 'guard_name' => 'web', 'proveedor_id' => $provId]
            );

            $clone->syncPermissions($permissions);
        }

        // Nota segura: NO borramos automáticamente roles de proveedores deseleccionados
        // (podrían estar asignados a usuarios). Si luego quieres, hacemos “limpieza” controlada.

        return redirect()->route('admin.roles.index')->with('success', 'Rol actualizado y sincronizado en proveedores seleccionados.');
    }


    public function destroy(Role $role)
    {
        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', 'Rol eliminado.');
    }

    private function permissionsForUi(): array
    {
        $all = Permission::query()->orderBy('name')->pluck('name')->all();

        // agrupar por "módulo" (prefijo antes del primer punto)
        $grouped = [];
        foreach ($all as $p) {
            $module = explode('.', $p, 2)[0] ?? 'otros';
            $grouped[$module][] = $p;
        }

        ksort($grouped);

        return [
            'all' => $all,
            'grouped' => $grouped,
        ];
    }
}
