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
                'seller' => $this->sellerSummary($user),
                'invoices' => [],
                'summary' => null,
                'customer' => null,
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
            'seller' => $this->sellerSummary($user),
            'invoices' => $sales->map(fn ($sale) => [
                'id' => $sale->id,
                'number' => $sale->invoice_number,
                'date' => $sale->date,
                'total' => (float) $sale->total,
                'paid' => $sale->payment_status?->value,
                'total_paid' => (float) $sale->payments->sum('amount'),
                // Una venta cancelada no deja saldo a cobrar.
                'pending_balance' => $sale->isCancelled()
                    ? 0.0
                    : round((float) $sale->total - (float) $sale->payments->sum('amount'), 2),
                'cancelled' => $sale->isCancelled(),
                'products' => $sale->products->map(fn ($p) => [
                    'name' => $p->name,
                    'quantity' => (int) $p->pivot->quantity,
                    'price' => (float) $p->pivot->unit_price,
                    'subtotal' => (float) $p->pivot->subtotal,
                ]),
                'payments' => $sale->payments->map(fn ($p) => [
                    'date' => $p->payment_date,
                    'amount' => (float) $p->amount,
                    'method' => $p->payment_method,
                ]),
                'deliveries' => $sale->deliveries->map(fn ($d) => [
                    'date' => $d->delivery_date,
                    'status' => $d->status,
                ]),
            ]),
            'summary' => [
                'total_purchases' => $totalCompras,
                'total_paid' => $totalPagado,
                'pending_balance' => $saldoPendiente,
                'credit' => (float) $customer->credit,
                'pending_deliveries' => $entregasPendientes,
                'total_invoices' => $ventasVigentes->count(),
            ],
            'customer' => [
                'name' => $customer->business_name,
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

        $monthSales = $own()->notCancelled()
            ->whereDate('sales.date', '>=', now()->startOfMonth()->toDateString())
            ->whereDate('sales.date', '<=', now()->endOfMonth()->toDateString());

        $toCollect = $own()->whereIn('sales.payment_status', PaymentStatus::owingCases())->with('payments')->get()
            ->sum(fn (Sale $sale) => (float) $sale->total - (float) $sale->payments->sum('amount'));

        return [
            'sold_this_month' => (float) (clone $monthSales)->sum('sales.total'),
            'sales_this_month' => (clone $monthSales)->count(),
            'to_collect' => round($toCollect, 2),
            'pending_deliveries' => Delivery::query()->pending()
                ->whereHas('sale', fn ($query) => $query->notCancelled()->visibleTo($user)->where('sales.user_id', $user->id))
                ->count(),
            'latest' => $own()->with('customer')->orderByDesc('sales.date')->orderByDesc('sales.created_at')->limit(5)->get()
                ->map(fn (Sale $sale) => [
                    'id' => $sale->id,
                    'number' => $sale->invoice_number,
                    'date' => $sale->date,
                    'customer' => $sale->customer?->business_name,
                    'total' => (float) $sale->total,
                    'status' => $sale->payment_status?->value,
                    'cancelled' => $sale->isCancelled(),
                ])->values(),
        ];
    }
}
