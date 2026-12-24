<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    /** Módulos del registro (log_name) con su nombre para mostrar. */
    private const MODULES = [
        'ventas' => 'Ventas',
        'clientes' => 'Clientes',
        'articulos' => 'Artículos',
        'proveedores' => 'Proveedores',
        'almacenes' => 'Almacenes',
        'puntos-venta' => 'Puntos de venta',
        'listas-precios' => 'Listas de precios',
        'usuarios' => 'Usuarios',
        'roles' => 'Roles',
        'empresa' => 'Empresa',
        'compras' => 'Compras',
        'transferencias' => 'Transferencias',
        'entregas' => 'Entregas',
    ];

    public function index(Request $request)
    {
        $module = $request->query('module');
        $userId = $request->query('user');

        $activities = Activity::with(['causer', 'subject'])
            ->when($module, fn ($query) => $query->whereIn('log_name', $module === 'ventas' ? ['ventas', 'default'] : [$module]))
            ->when($userId, fn ($query) => $query->where('causer_id', $userId))
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('ActivityLog/Index', [
            'activities' => $activities,
            'filters' => ['module' => $module ?: null, 'user' => $userId ?: null],
            'modules' => collect(self::MODULES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'users' => User::query()->whereIn('id', Activity::query()->select('causer_id')->whereNotNull('causer_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
