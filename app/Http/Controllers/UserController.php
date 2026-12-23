<?php

namespace App\Http\Controllers;

use App\Models\PointOfSale;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        return Inertia::render('Users/Index', [
            'users' => User::with(['roles', 'pointOfSale'])->paginate(10),
        ]);
    }

    public function create()
    {
        return Inertia::render('Users/Create', [
            'roles' => $this->assignableRoles(),
            'puntosVenta' => PointOfSale::active()->orderBy('is_default', 'desc')->orderBy('pos_number')->get(['id', 'name', 'pos_number', 'is_default']),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role_id' => 'required|exists:roles,id',
            'point_of_sale_id' => 'nullable|exists:points_of_sale,id',
        ]);

        $role = Role::find($request->role_id);
        $this->ensureCanGrant($role);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => bcrypt($request->password),
            'point_of_sale_id' => $this->resolvePosId($request, $role),
        ]);

        $user->assignRole($role->name);
        // El email lo cargó un administrador: no hace falta confirmarlo.
        $user->markEmailAsVerified();

        return redirect()->route('users.index');
    }

    public function edit(User $user)
    {
        return Inertia::render('Users/Edit', [
            'user' => $user->load(['pointOfSale', 'roles']),
            'roles' => $this->assignableRoles(),
            'puntosVenta' => PointOfSale::active()->orderBy('is_default', 'desc')->orderBy('pos_number')->get(['id', 'name', 'pos_number', 'is_default']),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->ensureCanManage($user);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'role_id' => 'nullable|exists:roles,id',
            'point_of_sale_id' => 'nullable|exists:points_of_sale,id',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        $role = $request->role_id ? Role::find($request->role_id) : null;
        $this->ensureCanGrant($role);

        if ($request->filled('password') && $user->is(auth()->user())) {
            return back()->with('error', 'Tu contraseña se cambia desde Configuración, pidiendo la actual.');
        }

        if ($role && $user->is(auth()->user()) && ! $user->hasRole($role->name)) {
            return back()->with('error', 'No podés cambiar tu propio rol.');
        }

        $previousRole = $user->roles->first()?->name;

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
            'point_of_sale_id' => $this->resolvePosId($request, $role),
        ]);

        if ($request->filled('password')) {
            $user->forceFill(['password' => $request->password, 'remember_token' => Str::random(60)])->save();
            ActivityRecorder::record('usuarios', 'password_changed', $user, ['label' => $user->name]);
        }

        if ($role) {
            $user->syncRoles($role->name);

            if ($previousRole !== $role->name) {
                ActivityRecorder::record('usuarios', 'role_changed', $user, [
                    'label' => $user->name,
                    'old' => ['role' => $previousRole],
                    'attributes' => ['role' => $role->name],
                ]);
            }
        }

        return redirect()->route('users.index');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Role> */
    private function assignableRoles()
    {
        return Role::query()
            ->when(! auth()->user()->hasRole('superadmin'), fn ($query) => $query->where('name', '!=', 'superadmin'))
            ->get();
    }

    /** Solo un superadministrador asigna ese rol. */
    private function ensureCanGrant(?Role $role): void
    {
        abort_if($role?->name === 'superadmin' && ! auth()->user()->hasRole('superadmin'), 403, 'Solo un superadministrador puede asignar ese rol.');
    }

    /** Solo un superadministrador edita o elimina a otro superadministrador. */
    private function ensureCanManage(User $user): void
    {
        abort_if($user->hasRole('superadmin') && ! auth()->user()->hasRole('superadmin'), 403, 'Solo un superadministrador puede operar a otro superadministrador.');
    }

    /**
     * PV asignado solo se persiste para vendedores.
     * Para admin/superadmin/cliente queda null.
     */
    private function resolvePosId(Request $request, ?Role $role): ?string
    {
        if ($role && $role->name === 'vendedor') {
            abort_if(! $request->point_of_sale_id, 422, 'Los vendedores deben tener un punto de venta asignado.');

            return $request->point_of_sale_id;
        }

        return null;
    }

    public function destroy(User $user)
    {
        $this->ensureCanManage($user);

        if ($user->is(auth()->user())) {
            return back()->with('error', 'No podés eliminar tu propio usuario.');
        }

        $user->delete();

        return redirect()->route('users.index');
    }
}
