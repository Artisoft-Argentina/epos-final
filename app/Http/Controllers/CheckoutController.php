<?php

namespace App\Http\Controllers;

use App\Enums\SaleCondition;
use App\Enums\SaleType;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\SalePayment;
use App\Models\Setting;
use App\Services\SaleService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\MercadoPagoConfig;

class CheckoutController extends Controller
{
    public function __construct(private readonly SaleService $saleService) {}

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

        try {
            $this->configureMercadoPago();

            $user = auth()->user();
            $setting = Setting::first();

            $customer = Customer::firstOrCreate(
                ['email' => $user->email],
                [
                    'business_name' => $user->name,
                    'tax_status' => 'Consumidor Final',
                ]
            );

            $sale = $this->saleService->create([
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

            $client = new PaymentClient;
            $createdPayment = $client->create($payment);

            if ($createdPayment->status === 'approved') {
                DB::transaction(function () use ($sale, $total, $user, $createdPayment) {
                    SalePayment::create([
                        'sale_id' => $sale->id,
                        'amount' => $total,
                        'payment_method' => 'mercadopago',
                        'payment_date' => now(),
                        'notes' => 'Pago ecommerce - ID: '.$createdPayment->id,
                        'user_id' => $user->id,
                    ]);

                    $sale->sale_condition = SaleCondition::Cash;
                    $sale->recalcPaymentStatus();

                    Cart::where('user_id', $user->id)->delete();
                });

                return redirect()->route('checkout.success', ['payment_id' => $createdPayment->id]);
            }

            if ($createdPayment->status === 'pending') {
                return redirect()->route('checkout.pending', ['payment_id' => $createdPayment->id]);
            }

            return redirect()->route('checkout.failure', ['status_detail' => $createdPayment->status_detail]);

        } catch (\Exception $e) {
            Log::error('Error en pago', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return redirect()->route('checkout.failure')->with('error', 'Error al procesar el pago: '.$e->getMessage());
        }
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
            ->get()
            ->each->resolveProductPrice();
    }

    private function cartTotal(Collection $cartItems): float
    {
        return round($cartItems->sum(fn (Cart $item) => $item->product->price * $item->quantity), 2);
    }
}
