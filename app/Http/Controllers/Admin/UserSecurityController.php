<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserSecurityController extends Controller
{
    public function edit(User $user)
    {
        $user->load(['proveedor:id,name']);

        $roles = Role::query()
            ->where(function ($q) use ($user) {
                $q->whereNull('proveedor_id')
                ->orWhere('proveedor_id', $user->proveedor_id);
            })
            ->orderBy('name')
            ->with('permissions:id,name')
            ->get(['id','name','proveedor_id']);

        $permissions = Permission::query()->orderBy('name')->pluck('name')->all();

        return Inertia::render('Admin/Users/EditSecurity', [
            'user' => [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'identificacion' => $user->identificacion,
                'regionalId' => $user->regionalId,       // ✅ existe así
                'proveedor_id' => $user->proveedor_id,   // ✅ existe así
                'proveedor' => $user->proveedor?->only(['id','name']),
                'is_promoter' => (bool) $user->is_promoter,
                'is_client' => (bool) $user->is_client,
            ],
            'roles' => $roles,
            'permissions' => $this->permissionsForUi($permissions),
            'assigned' => [
                'roles' => $user->roles()->pluck('name'),
                'direct_permissions' => $user->permissions()->pluck('name'),
            ],
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'roles' => ['array'],
            'roles.*' => ['string','exists:roles,name'],
            'direct_permissions' => ['array'],
            'direct_permissions.*' => ['string','exists:permissions,name'],
        ]);

        // (Opcional) Seguridad: no permitir asignar roles de otro proveedor
        $allowedRoleNames = Role::query()
            ->where(function ($q) use ($user) {
                $q->whereNull('proveedor_id')
                  ->orWhere('proveedor_id', $user->proveedor_id);
            })
            ->pluck('name')
            ->all();

        $roles = array_values(array_intersect($data['roles'] ?? [], $allowedRoleNames));

        $user->syncRoles($roles);
        $user->syncPermissions($data['direct_permissions'] ?? []);

        return redirect()->route('admin.users.security.edit', $user)->with('success', 'Datos guardados correctamente');
    }

    private function permissionsForUi(array $all): array
    {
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
