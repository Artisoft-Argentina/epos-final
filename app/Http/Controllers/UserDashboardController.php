<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Delivery;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserDashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $customer = $user->customer;

        if (! $customer) {
            return Inertia::render('user-dashboard', [
                'ventas' => $this->sellerSummary($user),
                'facturas' => [],
                'resumen' => null,
                'cliente' => null,
            ]);
        }

        $sales = Sale::with(['products', 'payments', 'deliveries'])
            ->where('customer_id', $customer->id)
            ->orderBy('date', 'desc')
            ->get();

        // Las ventas canceladas se listan (trazabilidad) pero no facturan ni
        // adeudan: lo pagado ya se acreditó al crédito del cliente. El resumen
        // tiene que dar lo mismo que el estado de cuenta del admin.
        $ventasVigentes = $sales->reject(fn ($sale) => $sale->isCancelled());

        $totalCompras = (float) $ventasVigentes->sum('total');
        $totalPagado = (float) $ventasVigentes->sum(fn ($s) => $s->payments->sum('amount'));
        $saldoPendiente = round($totalCompras - $totalPagado, 2);

        $entregasPendientes = $sales->flatMap(fn ($s) => $s->deliveries)
            ->where('status', 'pending')
            ->count();

        return Inertia::render('user-dashboard', [
            'ventas' => $this->sellerSummary($user),
            'facturas' => $sales->map(fn ($sale) => [
                'id' => $sale->id,
                'numero' => $sale->invoice_number,
                'fecha' => $sale->date,
                'total' => (float) $sale->total,
                'pagada' => $sale->payment_status?->value,
                'total_pagado' => (float) $sale->payments->sum('amount'),
                // Una venta cancelada no deja saldo a cobrar.
                'saldo_pendiente' => $sale->isCancelled()
                    ? 0.0
                    : round((float) $sale->total - (float) $sale->payments->sum('amount'), 2),
                'cancelada' => $sale->isCancelled(),
                'articulos' => $sale->products->map(fn ($p) => [
                    'nombre' => $p->name,
                    'cantidad' => (int) $p->pivot->quantity,
                    'precio' => (float) $p->pivot->unit_price,
                    'subtotal' => (float) $p->pivot->subtotal,
                ]),
                'pagos' => $sale->payments->map(fn ($p) => [
                    'fecha' => $p->payment_date,
                    'monto' => (float) $p->amount,
                    'metodo' => $p->payment_method,
                ]),
                'entregas' => $sale->deliveries->map(fn ($d) => [
                    'fecha' => $d->delivery_date,
                    'estado' => $d->status,
                ]),
            ]),
            'resumen' => [
                'total_compras' => $totalCompras,
                'total_pagado' => $totalPagado,
                'saldo_pendiente' => $saldoPendiente,
                'credito' => (float) $customer->credit,
                'entregas_pendientes' => $entregasPendientes,
                'total_facturas' => $ventasVigentes->count(),
            ],
            'cliente' => [
                'nombre' => $customer->business_name,
                'email' => $customer->email,
            ],
        ]);
    }

    /**
     * Lo que vendió el usuario: solo sus ventas (las de su punto de venta o sin uno) y sin las canceladas
     * en los totales. La cancelada se lista en las últimas, marcada, pero no suma ni deja saldo.
     *
     * @return array<string, mixed>
     */
    private function sellerSummary(User $user): array
    {
        $own = fn () => Sale::query()->visibleTo($user)->where('sales.user_id', $user->id);

        $monthSales = $own()->notCancelled()->whereBetween('sales.date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);

        $toCollect = $own()->whereIn('sales.payment_status', PaymentStatus::owingCases())->with('payments')->get()
            ->sum(fn (Sale $sale) => (float) $sale->total - (float) $sale->payments->sum('amount'));

        return [
            'vendido_mes' => (float) (clone $monthSales)->sum('sales.total'),
            'cantidad_mes' => (clone $monthSales)->count(),
            'por_cobrar' => round($toCollect, 2),
            'entregas_pendientes' => Delivery::query()->pending()
                ->whereHas('sale', fn ($query) => $query->notCancelled()->visibleTo($user)->where('sales.user_id', $user->id))
                ->count(),
            'ultimas' => $own()->with('customer')->orderByDesc('sales.date')->orderByDesc('sales.created_at')->limit(5)->get()
                ->map(fn (Sale $sale) => [
                    'id' => $sale->id,
                    'numero' => $sale->invoice_number,
                    'fecha' => $sale->date,
                    'cliente' => $sale->customer?->business_name,
                    'total' => (float) $sale->total,
                    'estado' => $sale->payment_status?->value,
                    'cancelada' => $sale->isCancelled(),
                ])->values(),
        ];
    }
}
