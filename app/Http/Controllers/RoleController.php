<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityRecorder;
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

        ActivityRecorder::record('roles', 'created', null, [
            'label' => $role->name,
            'attributes' => ['name' => $role->name, 'permissions' => $role->permissions()->pluck('name')->all()],
        ]);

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

        $previousName = $role->name;
        $previousPermissions = $role->permissions()->pluck('name')->all();

        $role->update(['name' => $request->name]);
        $role->syncPermissions($request->permissions ?? []);

        $this->recordChanges($role, $previousName, $previousPermissions);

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

        ActivityRecorder::record('roles', 'deleted', null, ['label' => $role->name]);

        return redirect()->route('roles.index');
    }

    /**
     * Deja constancia del renombre y de los permisos que se agregaron o se quitaron.
     *
     * @param  array<int, string>  $previousPermissions
     */
    private function recordChanges(Role $role, string $previousName, array $previousPermissions): void
    {
        $permissions = $role->permissions()->pluck('name')->all();
        $added = array_values(array_diff($permissions, $previousPermissions));
        $removed = array_values(array_diff($previousPermissions, $permissions));

        if ($previousName !== $role->name) {
            ActivityRecorder::record('roles', 'renamed', null, [
                'label' => $role->name,
                'old' => ['name' => $previousName],
                'attributes' => ['name' => $role->name],
            ]);
        }

        if ($added !== [] || $removed !== []) {
            ActivityRecorder::record('roles', 'permissions_changed', null, ['label' => $role->name, 'added' => $added, 'removed' => $removed]);
        }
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
