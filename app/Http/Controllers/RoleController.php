<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        return Inertia::render('Roles/Index', [
            'roles' => Role::withCount('permissions')->paginate(10),
        ]);
    }

    public function create()
    {
        return Inertia::render('Roles/Create', [
            'permissions' => Permission::orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:roles',
            'permissions' => 'array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $this->ensureCanGrant($request->permissions ?? []);

        $role = Role::create(['name' => $request->name, 'guard_name' => 'web']);
        $role->syncPermissions($request->permissions ?? []);

        return redirect()->route('roles.index');
    }

    public function edit(Role $role)
    {
        return Inertia::render('Roles/Edit', [
            'role' => $role,
            'permissions' => Permission::orderBy('name')->pluck('name'),
            'rolePermissions' => $role->permissions()->pluck('name'),
        ]);
    }

    public function update(Request $request, Role $role)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'permissions' => 'array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        if ($role->name === 'superadmin') {
            return back()->with('error', 'El rol superadmin tiene acceso a todo y no se edita.');
        }
        if (in_array($role->name, User::SYSTEM_ROLES, true) && $request->name !== $role->name) {
            return back()->with('error', "El rol {$role->name} no se puede renombrar.");
        }
        $this->ensureCanGrant($request->permissions ?? []);

        $role->update(['name' => $request->name]);
        $role->syncPermissions($request->permissions ?? []);

        return redirect()->route('roles.index');
    }

    public function destroy(Role $role)
    {
        if (in_array($role->name, User::SYSTEM_ROLES, true)) {
            return back()->with('error', "El rol {$role->name} no se puede eliminar.");
        }
        if ($role->users()->exists()) {
            return back()->with('error', "El rol {$role->name} tiene usuarios: pasalos a otro rol antes de eliminarlo.");
        }

        $role->delete();

        return redirect()->route('roles.index');
    }

    /**
     * Un administrador solo da los permisos que él tiene; el superadministrador, todos.
     *
     * @param  array<int, string>  $permissions
     */
    private function ensureCanGrant(array $permissions): void
    {
        $user = auth()->user();
        abort_if(
            ! $user->hasRole('superadmin') && array_diff($permissions, $user->getAllPermissions()->pluck('name')->all()) !== [],
            403,
            'No podés dar permisos que no tenés.'
        );
    }
}
