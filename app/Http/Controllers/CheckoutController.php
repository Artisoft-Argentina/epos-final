<?php

namespace App\Http\Controllers;

use App\Enums\SaleType;
use App\Models\Cart;
use App\Models\Delivery;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Stock;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomerLinkService;
use App\Services\MercadoPagoPaymentService;
use App\Services\SaleService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;

class CheckoutController extends Controller
{
    /** Estados de MercadoPago en los que seguro no se cobró. */
    private const REJECTED_STATUSES = ['rejected', 'cancelled'];

    public function __construct(private readonly SaleService $saleService, private readonly CustomerLinkService $customerLinks, private readonly MercadoPagoPaymentService $mercadoPago) {}

    public function index()
    {
        if (! auth()->check()) {
            // Guardar URL de retorno y redirigir a login
            session(['url.intended' => route('checkout.index')]);

            return redirect()->route('login')->with('message', 'Inicia sesión para continuar con tu compra');
        }

        $cartItems = $this->cartItems();

        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Tu carrito está vacío');
        }

        $total = $this->cartTotal($cartItems);
        $publicKey = Setting::first()?->mp_public_key ?: config('mercadopago.public_key');

        return Inertia::render('ecommerce/checkout', compact('cartItems', 'total', 'publicKey'));
    }

    public function createPayment(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'payment_method_id' => 'required|string',
            'installments' => 'required|integer|min:1',
            'issuer_id' => 'nullable',
        ]);

        if (! auth()->check()) {
            return redirect()->route('login')->with('error', 'Debes iniciar sesión para realizar el pago');
        }

        $cartItems = $this->cartItems();

        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Tu carrito está vacío');
        }

        $unavailable = $cartItems->first(fn (Cart $item) => ! $item->product->isOnSale());

        if ($unavailable) {
            return redirect()->route('cart.index')
                ->with('error', "«{$unavailable->product->name}» ya no está disponible en la tienda. Quitalo del carrito para seguir.");
        }

        $setting = Setting::first();

        try {
            $this->configureMercadoPago();

            $user = auth()->user();

            $customer = $this->customerLinks->linkOrCreateFor($user);

            $result = DB::transaction(function () use ($cartItems, $setting, $customer, $user) {
                $warehouseId = $setting?->default_ecommerce_warehouse_id ?? Warehouse::isDefault()->value('id');

                $this->lockStockOf($cartItems, $warehouseId);

                $outOfStock = $this->firstOutOfStock($cartItems, $warehouseId);

                if ($outOfStock) {
                    return $outOfStock;
                }

                return $this->saleService->create([
                    'customer_id' => $customer->id,
                    'sale_type' => SaleType::Ecommerce->value,
                    'point_of_sale_id' => $setting?->default_ecommerce_point_of_sale_id,
                    'warehouse_id' => $setting?->default_ecommerce_warehouse_id,
                    'items' => $cartItems->map(fn (Cart $item) => [
                        'product_id' => $item->product_id,
                        'quantity' => $item->quantity,
                        'price' => $item->product->price,
                    ])->all(),
                ], $user);
            });

            if ($result instanceof Cart) {
                return redirect()->route('cart.index')
                    ->with('error', "No hay stock suficiente de «{$result->product->name}». Ajustá la cantidad para seguir.");
            }

            $sale = $result;
        } catch (\Exception $e) {
            Log::error('Error al preparar el pago', ['message' => $e->getMessage(), 'user_id' => auth()->id()]);

            return redirect()->route('checkout.failure')->with('error', 'Error al procesar el pago: '.$e->getMessage());
        }

        $total = (float) $sale->total;

        $payment = [
            'transaction_amount' => $total,
            'token' => $request->token,
            'description' => 'Compra en tienda online',
            'installments' => (int) $request->installments,
            'payment_method_id' => $request->payment_method_id,
            'external_reference' => (string) $sale->id,
            'payer' => [
                'email' => $user->email,
            ],
        ];

        if ($request->filled('issuer_id')) {
            $payment['issuer_id'] = $request->issuer_id;
        }

        try {
            $createdPayment = (new PaymentClient)->create($payment);

            if ($createdPayment->status === 'approved') {
                $outcome = DB::transaction(function () use ($sale, $total, $user, $createdPayment) {
                    $outcome = $this->mercadoPago->registerApprovedPayment($sale, $createdPayment->id, $total);

                    Cart::where('user_id', $user->id)->delete();

                    return $outcome;
                });

                if ($outcome === MercadoPagoPaymentService::REGISTERED) {
                    $this->mercadoPago->queueFollowUp($sale);
                }

                return redirect()->route('checkout.success', ['payment_id' => $createdPayment->id]);
            }
        } catch (\Throwable $e) {
            $status = $e instanceof MPApiException ? $e->getApiResponse()->getStatusCode() : null;

            Log::error('Error en pago', [
                'message' => $e->getMessage(),
                'status' => $status,
                'sale_id' => $sale->id,
                'payment_id' => isset($createdPayment) ? $createdPayment->id : null,
            ]);

            // Un 4xx es un rechazo. Cualquier otra falla deja en duda si se cobró.
            return $status >= 400 && $status < 500
                ? $this->rejectPayment($sale)
                : $this->waitForPayment($user);
        }

        return in_array($createdPayment->status, self::REJECTED_STATUSES, true)
            ? $this->rejectPayment($sale)
            : $this->waitForPayment($user, $createdPayment->id);
    }

    /**
     * Bloquea las filas de stock del carrito, siempre en el mismo orden, hasta que termine la transacción: dos pagos
     * simultáneos esperan su turno y el segundo ve la reserva (la entrega pendiente) que dejó el primero.
     */
    private function lockStockOf(Collection $cartItems, string $warehouseId): void
    {
        Stock::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_id', $cartItems->pluck('product_id'))
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get();
    }

    /** El primer artículo del carrito que el almacén de la tienda no alcanza a cubrir, antes de cobrar. */
    private function firstOutOfStock(Collection $cartItems, string $warehouseId): ?Cart
    {
        return $cartItems->first(fn (Cart $item) => $this->availableUnits($item->product_id, $warehouseId) < $item->quantity);
    }

    /** Lo que hay en el almacén menos lo que ya reservan las entregas pendientes. */
    private function availableUnits(string $productId, string $warehouseId): int
    {
        $onHand = (int) Stock::query()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->value('quantity');
        $reserved = (int) Delivery::query()->pending()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->sum('quantity');

        return $onHand - $reserved;
    }

    /** No hubo cobro: se anula la venta y el carrito queda para reintentar. */
    private function rejectPayment(Sale $sale): RedirectResponse
    {
        $this->saleService->cancel($sale);

        return redirect()->route('checkout.failure')
            ->with('error', 'El pago fue rechazado. Revisá los datos o probá con otro medio de pago.');
    }

    /** El cobro puede concretarse: la venta queda pendiente y se vacía el carrito para que no pague dos veces. */
    private function waitForPayment(User $user, int|string|null $paymentId = null): RedirectResponse
    {
        Cart::where('user_id', $user->id)->delete();

        return redirect()->route('checkout.pending', array_filter(['payment_id' => $paymentId]));
    }

    public function success(Request $request)
    {
        return Inertia::render('ecommerce/payment-success', [
            'payment_id' => $request->get('payment_id'),
        ]);
    }

    public function failure(Request $request)
    {
        return Inertia::render('ecommerce/payment-failure', [
            'error' => session('error') ?: 'Error al procesar el pago',
        ]);
    }

    public function pending(Request $request)
    {
        return Inertia::render('ecommerce/payment-pending', [
            'payment_id' => $request->get('payment_id'),
        ]);
    }

    public function getPaymentStatus($paymentId)
    {
        try {
            $this->configureMercadoPago();

            $client = new PaymentClient;
            $payment = $client->get($paymentId);

            return response()->json([
                'id' => $payment->id,
                'status' => $payment->status,
                'status_detail' => $payment->status_detail,
                'transaction_amount' => $payment->transaction_amount,
                'external_reference' => $payment->external_reference,
                'date_created' => $payment->date_created,
                'date_approved' => $payment->date_approved,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'No se pudo consultar el pago',
                'message' => $e->getMessage(),
            ], 404);
        }
    }

    private function configureMercadoPago(): void
    {
        MercadoPagoConfig::setAccessToken(
            (string) (Setting::first()?->mp_access_token ?: config('mercadopago.access_token'))
        );
    }

    /** Carrito del usuario logueado, con el precio online ya resuelto en cada producto. */
    private function cartItems(): Collection
    {
        return Cart::with(['product.images', 'product.priceLists'])
            ->where('user_id', auth()->id())
            ->whereHas('product')
            ->get()
            ->each->resolveProductPrice();
    }

    private function cartTotal(Collection $cartItems): float
    {
        return round($cartItems->sum(fn (Cart $item) => $item->product->price * $item->quantity), 2);
    }
}
