<?php

use App\Enums\PaymentStatus;
use App\Enums\SaleCondition;
use App\Enums\SaleType;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Database\Seeders\InitSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Net\MPDefaultHttpClient;
use MercadoPago\Net\MPHttpClient;
use MercadoPago\Net\MPRequest;
use MercadoPago\Net\MPResponse;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Reemplaza el cliente HTTP de MercadoPago: ningún test sale a internet.
 * Recibe el estado del pago, un código de error HTTP, o 0 para cortar la conexión.
 */
function fakeMercadoPago(string|int $status): void
{
    MercadoPagoConfig::setHttpClient(new class($status) implements MPHttpClient
    {
        public function __construct(private string|int $status) {}

        public function send(MPRequest $request): MPResponse
        {
            if ($this->status === 0) {
                throw new Exception('timeout');
            }
            if (is_int($this->status)) {
                throw new MPApiException('Api error', new MPResponse($this->status, []));
            }

            return new MPResponse(201, ['id' => 987, 'status' => $this->status, 'status_detail' => 'detalle',
                'transaction_amount' => 360, 'external_reference' => 'venta', 'date_created' => '2026-01-01', 'date_approved' => '2026-01-01']);
        }
    });
}

beforeEach(function () {
    $this->seed([RoleSeeder::class, InitSeeder::class, SettingsSeeder::class]);
    config(['mercadopago.access_token' => 'TEST-token']);

    $this->user = User::factory()->create()->assignRole('cliente');
    $this->actingAs($this->user);

    $this->product = Product::create([
        'sku' => 'ART-1', 'name' => 'Martillo', 'unit' => 'UN', 'cost' => 100, 'tax_rate' => 21,
        'min_stock' => 0, 'category_id' => Category::create(['name' => 'General'])->id, 'active' => true,
    ]);

    foreach (['POS' => 150, 'Online' => 180] as $name => $price) {
        PriceList::create([
            'name' => $name, 'percentage' => 0, 'pricing_strategy' => 'list', 'active' => true,
            'default_pos' => $name === 'POS', 'default_ecommerce' => $name === 'Online',
        ])->products()->attach($this->product->id, ['price' => $price, 'is_manual' => false]);
    }

    $this->warehouse = Warehouse::isDefault()->first();
    stockUp(10);

    $this->payload = ['token' => 'tok', 'payment_method_id' => 'visa', 'installments' => 1];
});

/** Deja el artículo con exactamente esa cantidad en el almacén de la tienda. */
function stockUp(int $quantity): void
{
    $stock = Stock::forProductInWarehouse(test()->product->id, test()->warehouse->id);
    $stock->update(['quantity' => 0]);
    app(StockMovementService::class)->record($stock->fresh(), StockMovement::TYPE_PURCHASE_ENTRY, $quantity);
}

afterEach(fn () => MercadoPagoConfig::setHttpClient(new MPDefaultHttpClient));

function fillCart(int $quantity = 2): Cart
{
    return Cart::create([
        'user_id' => test()->user->id, 'product_id' => test()->product->id, 'quantity' => $quantity,
    ]);
}

it('muestra carrito y checkout con el precio de la lista online', function () {
    fillCart();

    $this->get('/cart')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('cartItems.0.product.price', 180)
        ->missing('cartItems.0.product.price_lists'));

    $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ecommerce/checkout')
        ->where('cartItems.0.product.name', 'Martillo')
        ->missing('cartItems.0.product.price_lists')
        ->where('total', 360));
});

it('usa la lista del POS si no hay una lista online', function () {
    PriceList::where('name', 'Online')->update(['default_ecommerce' => false]);

    expect($this->product->fresh()->ecommerce_price)->toBe(150.0);
});

it('permite al dueño modificar su carrito, y a otro usuario no', function () {
    $item = fillCart();

    $this->patch("/cart/{$item->id}", ['quantity' => 5])->assertRedirect();
    expect($item->fresh()->quantity)->toBe(5);

    $this->actingAs(User::factory()->create()->assignRole('cliente'))
        ->patch("/cart/{$item->id}", ['quantity' => 9])->assertForbidden();
});

it('TIE-07 con pago aprobado registra venta, pago y entrega, y vacía el carrito', function () {
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)
        ->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    $sale = Sale::sole();
    expect($sale)
        ->sale_type->toBe(SaleType::Ecommerce)
        ->payment_status->toBe(PaymentStatus::Paid)
        ->sale_condition->toBe(SaleCondition::Cash)
        ->invoice_number->toBe(1);
    expect((float) $sale->total)->toBe(360.0);
    expect($sale->customer->email)->toBe($this->user->email);
    expect($sale->payments()->sole()->payment_method)->toBe('mercadopago');
    expect($sale->deliveries()->sole()->status)->toBe(Delivery::STATUS_PENDING);
    expect(Cart::count())->toBe(0);
});

it('TIE-08 con el pago en proceso deja la venta pendiente y vacía el carrito para no cobrar dos veces', function (string $status) {
    fakeMercadoPago($status);
    fillCart();

    $this->post('/checkout/payment', $this->payload)
        ->assertRedirect(route('checkout.pending', ['payment_id' => 987]));

    expect(Sale::sole())->payment_status->toBe(PaymentStatus::Pending)->payments->toBeEmpty();
    expect(Cart::count())->toBe(0);
})->with(['pending', 'in_process', 'authorized']);

it('TIE-08 con el pago rechazado anula la venta y su entrega, y conserva el carrito', function (string|int $response) {
    fakeMercadoPago($response);
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.failure'));

    expect(Sale::sole())->payment_status->toBe(PaymentStatus::Cancelled)->payments->toBeEmpty();
    expect(Delivery::sole()->status)->toBe(Delivery::STATUS_CANCELLED);
    expect(Cart::count())->toBe(1);
})->with(['tarjeta rechazada' => 'rejected', 'datos inválidos' => 400]);

it('TIE-09 no cobra ni crea la venta si no hay stock suficiente', function () {
    fakeMercadoPago('approved');
    fillCart(quantity: 3);
    stockUp(2);

    $this->post('/checkout/payment', $this->payload)
        ->assertRedirect(route('cart.index'))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Martillo'));

    expect(Sale::count())->toBe(0)
        ->and(Cart::count())->toBe(1);
});

it('TIE-09 vende lo que hay hasta agotar el stock', function () {
    fakeMercadoPago('approved');
    fillCart(quantity: 3);
    stockUp(3);

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    expect(Sale::count())->toBe(1);
});

it('TIE-08 si no se sabe si se cobró, no anula la venta ni deja volver a pagar', function (int $response) {
    fakeMercadoPago($response);
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.pending'));

    expect(Sale::sole()->payment_status)->toBe(PaymentStatus::Pending);
    expect(Cart::count())->toBe(0);
})->with(['error de MercadoPago' => 500, 'conexión cortada' => 0]);

it('el carrito funciona aunque se haya eliminado un producto', function () {
    fakeMercadoPago('approved');
    fillCart();
    $deleted = $this->product->replicate()->fill(['sku' => 'ART-2']);
    $deleted->save();
    Cart::create(['user_id' => $this->user->id, 'product_id' => $deleted->id, 'quantity' => 1]);
    $deleted->delete();

    $this->get('/cart')->assertOk()->assertInertia(fn (Assert $page) => $page->has('cartItems', 1));
    $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page->has('cartItems', 1)->where('total', 360));

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));
    expect((float) Sale::sole()->total)->toBe(360.0);
});

it('no crea ventas con el carrito vacío', function () {
    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('cart.index'));

    expect(Sale::count())->toBe(0);
});

it('reutiliza el cliente existente', function () {
    fakeMercadoPago('approved');
    $customer = Customer::create(['business_name' => 'Ya existía', 'email' => $this->user->email, 'tax_status' => 'CF']);
    fillCart();

    $this->post('/checkout/payment', $this->payload);

    expect(Customer::count())->toBe(1);
    expect(Sale::sole()->customer_id)->toBe($customer->id);
});

it('consulta el estado de un pago', function () {
    fakeMercadoPago('approved');

    $this->get('/payment/987/status')->assertOk()->assertJson(['id' => 987, 'status' => 'approved']);
});

it('lista en mis compras solo las del cliente', function () {
    $this->get('/my-purchases')->assertOk()->assertInertia(fn (Assert $page) => $page->has('sales', 0));

    fakeMercadoPago('approved');
    fillCart();
    $this->post('/checkout/payment', $this->payload);

    $this->get('/my-purchases')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('user/purchases')
        ->has('sales', 1)
        ->where('sales.0.payment_status', 'paid')
        ->where('sales.0.products.0.pivot.name', 'Martillo'));

    $this->actingAs(User::factory()->create()->assignRole('cliente'))
        ->get('/my-purchases')->assertInertia(fn (Assert $page) => $page->has('sales', 0));
});

it('TIE-10 no cobra un artículo que se desactivó o se despublicó con el carrito armado', function (array $change) {
    fakeMercadoPago('approved');
    fillCart();
    $this->product->update($change);

    $this->post('/checkout/payment', $this->payload)
        ->assertRedirect(route('cart.index'))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Martillo'));

    expect(Sale::count())->toBe(0)->and(Cart::count())->toBe(1);
})->with(['desactivado' => [['active' => false]], 'despublicado' => [['published' => false]]]);

it('CLI-11 cobra a nombre del cliente vinculado al usuario aunque tenga otro email', function () {
    fakeMercadoPago('approved');
    $customer = Customer::create(['business_name' => 'Vinculado', 'email' => 'otro@example.com', 'tax_status' => 'CF', 'user_id' => $this->user->id]);
    fillCart();

    $this->post('/checkout/payment', $this->payload);

    expect(Customer::count())->toBe(1)->and(Sale::sole()->customer_id)->toBe($customer->id);
});

it('TIE-12 no vende lo que ya está reservado por una compra con la entrega pendiente', function () {
    fakeMercadoPago('approved');
    stockUp(2);
    fillCart(quantity: 2);
    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));
    expect(Delivery::sole()->status)->toBe(Delivery::STATUS_PENDING);

    $other = User::factory()->create()->assignRole('cliente');
    $this->actingAs($other);
    Cart::create(['user_id' => $other->id, 'product_id' => $this->product->id, 'quantity' => 1]);

    $this->post('/checkout/payment', $this->payload)
        ->assertRedirect(route('cart.index'))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Martillo'));

    expect(Sale::count())->toBe(1)
        ->and(Cart::where('user_id', $other->id)->count())->toBe(1);
});

it('TIE-12 libera lo reservado cuando la compra se anula o se entrega', function () {
    fakeMercadoPago('approved');
    stockUp(2);
    fillCart(quantity: 2);
    $this->post('/checkout/payment', $this->payload);
    $sale = Sale::sole();

    app(\App\Services\SaleService::class)->cancel($sale);

    $other = User::factory()->create()->assignRole('cliente');
    $this->actingAs($other);
    Cart::create(['user_id' => $other->id, 'product_id' => $this->product->id, 'quantity' => 2]);
    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    expect(Sale::count())->toBe(2);
});

it('TIE-23 verifica el stock dentro de la misma transacción que crea la venta y reserva la entrega', function () {
    fakeMercadoPago('approved');
    stockUp(2);
    fillCart(quantity: 2);

    $baseline = \Illuminate\Support\Facades\DB::transactionLevel();
    $levels = [];
    \Illuminate\Support\Facades\DB::listen(function ($query) use (&$levels) {
        if (str_starts_with($query->sql, 'select "quantity" from "stocks"') || str_contains($query->sql, 'sum("quantity") as aggregate from "deliveries"')) {
            $levels[] = \Illuminate\Support\Facades\DB::transactionLevel();
        }
    });

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    expect($levels)->not->toBeEmpty()
        ->and(collect($levels)->every(fn (int $level) => $level > $baseline))->toBeTrue()
        ->and(Delivery::sole()->status)->toBe(Delivery::STATUS_PENDING);
});

it('TIE-23 si el stock no alcanza al verificarlo con el bloqueo, no crea la venta ni cobra', function () {
    fakeMercadoPago('approved');
    stockUp(1);
    fillCart(quantity: 2);

    $this->post('/checkout/payment', $this->payload)
        ->assertRedirect(route('cart.index'))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Martillo'));

    expect(Sale::count())->toBe(0)->and(Cart::count())->toBe(1);
});

/**
 * Hace que MercadoPago responda a la consulta del pago con los datos indicados (o con un error HTTP, o 0 para cortar
 * la conexión). Devuelve un contador con las consultas recibidas.
 */
function fakeMercadoPagoLookup(array|int $payment): object
{
    $calls = new class
    {
        public int $count = 0;
    };

    MercadoPagoConfig::setHttpClient(new class($payment, $calls) implements MPHttpClient
    {
        public function __construct(private array|int $payment, private object $calls) {}

        public function send(MPRequest $request): MPResponse
        {
            $this->calls->count++;

            if ($this->payment === 0) {
                throw new Exception('timeout');
            }
            if (is_int($this->payment)) {
                throw new MPApiException('Api error', new MPResponse($this->payment, []));
            }

            return new MPResponse(200, $this->payment);
        }
    });

    return $calls;
}

/** Una venta de la tienda con el pago en proceso, lista para que MercadoPago avise después. */
function pendingEcommerceSale(): Sale
{
    fakeMercadoPago('in_process');
    fillCart();
    test()->post('/checkout/payment', test()->payload);

    return Sale::sole();
}

function webhookSecret(): string
{
    Setting::first()->update(['mp_webhook_secret' => 'clave-secreta-del-webhook']);

    return 'clave-secreta-del-webhook';
}

/** Aviso de MercadoPago firmado como lo hace MercadoPago. Con `$signature` null calcula la firma válida. */
function mercadoPagoNotice(string $paymentId = '987', ?string $signature = null, string $type = 'payment'): Illuminate\Testing\TestResponse
{
    $manifest = 'id:'.strtolower($paymentId).';request-id:req-1;ts:1700000000;';
    $signature ??= hash_hmac('sha256', $manifest, 'clave-secreta-del-webhook');

    return test()->postJson('/api/mercadopago/webhook?data.id='.$paymentId, ['type' => $type, 'data' => ['id' => $paymentId]], [
        'x-signature' => 'ts=1700000000,v1='.$signature,
        'x-request-id' => 'req-1',
    ]);
}

/** @return array<string, mixed> */
function mercadoPagoPayment(Sale $sale, string $status = 'approved', ?float $amount = null): array
{
    return ['id' => 987, 'status' => $status, 'status_detail' => 'x', 'transaction_amount' => $amount ?? (float) $sale->total,
        'external_reference' => (string) $sale->id, 'date_created' => '2026-01-01', 'date_approved' => '2026-01-01'];
}

it('TIE-13 el aviso de un pago aprobado registra el cobro de la venta pendiente, una sola vez', function () {
    $sale = pendingEcommerceSale();
    webhookSecret();
    $lookup = fakeMercadoPagoLookup(mercadoPagoPayment($sale));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'registered']);
    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'duplicate']);

    $sale->refresh();
    expect($sale)->payment_status->toBe(PaymentStatus::Paid)->sale_condition->toBe(SaleCondition::Cash)
        ->and($sale->payments)->toHaveCount(1)
        ->and($sale->payments->first())->payment_method->toBe('mercadopago')->notes->toBe('Pago ecommerce - ID: 987')->user_id->toBe($this->user->id)
        ->and((float) $sale->payments->first()->amount)->toBe(360.0)
        ->and($sale->deliveries()->sole()->status)->toBe(Delivery::STATUS_PENDING)
        ->and($lookup->count)->toBe(2);
});

it('TIE-13 el aviso de un pago que el checkout ya registró no lo duplica', function () {
    fakeMercadoPago('approved');
    fillCart();
    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));
    $sale = Sale::sole();
    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'duplicate']);

    expect($sale->payments()->count())->toBe(1)->and($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('TIE-14 el aviso de un pago rechazado o cancelado anula la venta pendiente y su entrega', function (string $status) {
    $sale = pendingEcommerceSale();
    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale, $status));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'cancelled']);

    expect($sale->fresh())->payment_status->toBe(PaymentStatus::Cancelled)
        ->and($sale->deliveries()->sole()->status)->toBe(Delivery::STATUS_CANCELLED);
})->with(['rejected', 'cancelled']);

it('TIE-14 los avisos de estados intermedios no cambian la venta, y una venta ya pagada no se anula', function () {
    $sale = pendingEcommerceSale();
    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale, 'in_process'));
    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'ignored']);
    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Pending);

    fakeMercadoPagoLookup(mercadoPagoPayment($sale));
    mercadoPagoNotice()->assertJson(['status' => 'registered']);

    fakeMercadoPagoLookup(mercadoPagoPayment($sale, 'rejected'));
    mercadoPagoNotice()->assertJson(['status' => 'ignored']);
    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('TIE-15 sin firma válida responde 401 y no consulta ni cambia nada', function (?string $signature, bool $withSecret) {
    $sale = pendingEcommerceSale();
    $withSecret && webhookSecret();
    $lookup = fakeMercadoPagoLookup(mercadoPagoPayment($sale));
    $signature ??= str_repeat('0', 64);

    mercadoPagoNotice('987', $signature)->assertUnauthorized();

    expect($lookup->count)->toBe(0)->and($sale->fresh()->payment_status)->toBe(PaymentStatus::Pending);
})->with([
    'firma alterada' => [null, true],
    'firma de otra clave' => [hash_hmac('sha256', 'id:987;request-id:req-1;ts:1700000000;', 'otra-clave'), true],
    'sin clave configurada' => [hash_hmac('sha256', 'id:987;request-id:req-1;ts:1700000000;', ''), false],
]);

it('TIE-15 sin encabezado de firma responde 401', function () {
    $sale = pendingEcommerceSale();
    webhookSecret();
    $lookup = fakeMercadoPagoLookup(mercadoPagoPayment($sale));

    $this->postJson('/api/mercadopago/webhook?data.id=987', ['type' => 'payment', 'data' => ['id' => '987']])->assertUnauthorized();

    expect($lookup->count)->toBe(0);
});

it('TIE-15 ignora los avisos que no corresponden a una venta de la tienda o no se pueden aplicar', function (string $case) {
    $sale = pendingEcommerceSale();
    webhookSecret();
    $payment = mercadoPagoPayment($sale);

    match ($case) {
        'otro tema' => null,
        'venta inexistente' => $payment['external_reference'] = '00000000-0000-0000-0000-000000000000',
        'referencia ajena' => $payment['external_reference'] = 'otro-sistema',
        'venta del mostrador' => $sale->update(['sale_type' => SaleType::Pos]),
    };
    $lookup = fakeMercadoPagoLookup($payment);

    mercadoPagoNotice('987', null, $case === 'otro tema' ? 'merchant_order' : 'payment')->assertOk()->assertJson(['status' => 'ignored']);

    expect($sale->payments()->count())->toBe(0)->and($lookup->count)->toBe($case === 'otro tema' ? 0 : 1);
})->with(['otro tema', 'venta inexistente', 'referencia ajena', 'venta del mostrador']);

it('TIE-15 ignora un pago que MercadoPago no conoce y pide reintentar si no responde', function () {
    pendingEcommerceSale();
    webhookSecret();

    fakeMercadoPagoLookup(404);
    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'ignored']);

    fakeMercadoPagoLookup(0);
    mercadoPagoNotice()->assertStatus(500);

    fakeMercadoPagoLookup(503);
    mercadoPagoNotice()->assertStatus(500);
});

it('TIE-13 un pago aprobado que no se puede aplicar a su venta se suma al crédito del cliente, una sola vez', function (string $case) {
    $sale = pendingEcommerceSale();
    webhookSecret();
    $amount = (float) $sale->total;

    if ($case === 'venta cancelada') {
        app(App\Services\SaleService::class)->cancel($sale);
    } else {
        $amount = 100.0;
    }
    $customer = $sale->customer;
    $creditBefore = (float) $customer->fresh()->credit;
    fakeMercadoPagoLookup(mercadoPagoPayment($sale, 'approved', $amount));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'credited']);
    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'duplicate']);

    $sale->refresh();
    expect((float) $customer->fresh()->credit)->toBe($creditBefore + $amount)
        ->and($sale->payments()->count())->toBe(0)
        ->and($sale->payment_status)->toBe($case === 'venta cancelada' ? PaymentStatus::Cancelled : PaymentStatus::Pending);
})->with(['venta cancelada', 'importe distinto']);

/**
 * ARCA simulado para la factura automática: numera, autoriza, rechaza (`reject`) o corta la conexión (`down`).
 *
 * @return object{sent: array<int, string>, mode: ?string}
 */
function fakeShopArca(?string $mode = null): object
{
    $arca = (object) ['sent' => [], 'mode' => $mode];
    Cache::put('afip_auth_wsfe', ['token' => 'TOKEN', 'sign' => 'SIGN']);

    Http::preventStrayRequests();
    Http::fake(['wswhomo.afip.gov.ar/*' => function (Illuminate\Http\Client\Request $request) use ($arca) {
        $method = trim(substr($request->header('SOAPAction')[0], strlen('"http://ar.gov.afip.dif.FEV1/')), '"');
        $reply = fn (string $xml) => Http::response('<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            ."<{$method}Response xmlns=\"http://ar.gov.afip.dif.FEV1/\"><{$method}Result>{$xml}</{$method}Result></{$method}Response></soap:Body></soap:Envelope>");

        if ($method === 'FECompUltimoAutorizado') {
            return $reply('<CbteNro>'.count($arca->sent).'</CbteNro>');
        }
        if ($arca->mode === 'down') {
            throw new Illuminate\Http\Client\ConnectionException('timeout');
        }
        if ($arca->mode === 'reject') {
            return $reply('<FeCabResp><Resultado>R</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><Resultado>R</Resultado><Observaciones><Obs><Code>10016</Code><Msg>Fecha fuera de rango</Msg></Obs></Observaciones><CAE></CAE></FECAEDetResponse></FeDetResp>');
        }

        $arca->sent[] = $request->body();
        $number = count($arca->sent);

        return $reply("<FeCabResp><Resultado>A</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><CbteDesde>{$number}</CbteDesde><Resultado>A</Resultado><CAE>7600000000000{$number}</CAE><CAEFchVto>20261225</CAEFchVto></FECAEDetResponse></FeDetResp>");
    }]);

    return $arca;
}

/** Deja prendida la factura automática de las compras online. */
function autoInvoiceOn(): void
{
    Setting::first()->update(['auto_invoice_online' => true]);
}

it('TIE-17 con la factura automática activada, el pago aprobado del checkout queda autorizado en ARCA', function () {
    autoInvoiceOn();
    $arca = fakeShopArca();
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    $sale = Sale::sole();
    expect($arca->sent)->toHaveCount(1)
        ->and($sale)->afip_authorized->toBeTrue()->cae->toBe('76000000000001')->payment_status->toBe(PaymentStatus::Paid);
});

it('TIE-17 con la opción apagada, que es como viene, no se factura', function () {
    $arca = fakeShopArca();
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    expect(Setting::first()->auto_invoice_online)->toBeFalse()
        ->and($arca->sent)->toBeEmpty()
        ->and(Sale::sole()->cae)->toBeNull();
});

it('TIE-17 el aviso de MercadoPago que aprueba el pago también factura, y uno repetido no factura otra vez', function () {
    $sale = pendingEcommerceSale();
    autoInvoiceOn();
    $arca = fakeShopArca();
    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'registered']);
    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'duplicate']);

    expect($arca->sent)->toHaveCount(1)->and($sale->fresh())->cae->toBe('76000000000001');
});

it('TIE-17 un pago que se acredita al cliente porque la venta estaba cancelada no factura', function () {
    $sale = pendingEcommerceSale();
    app(App\Services\SaleService::class)->cancel($sale);
    autoInvoiceOn();
    $arca = fakeShopArca();
    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'credited']);

    expect($arca->sent)->toBeEmpty()->and($sale->fresh()->cae)->toBeNull();
});

it('TIE-18 si ARCA rechaza o no responde, la compra se confirma igual y la venta queda pagada y sin CAE', function (string $mode) {
    Mail::fake();
    autoInvoiceOn();
    fakeShopArca($mode);
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    $sale = Sale::sole();
    expect($sale)->payment_status->toBe(PaymentStatus::Paid)->cae->toBeNull()->afip_authorized->toBeFalse()
        ->and($sale->payments)->toHaveCount(1)
        ->and(Cart::query()->count())->toBe(0);
    Mail::assertSent(App\Mail\PurchaseConfirmationMail::class);
})->with(['reject', 'down']);

it('TIE-19 al aprobarse el pago llega la confirmación con el detalle de lo comprado, una sola vez', function () {
    Mail::fake();
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect();

    $sale = Sale::sole();
    Mail::assertSent(App\Mail\PurchaseConfirmationMail::class, 1);
    Mail::assertSent(App\Mail\PurchaseConfirmationMail::class, function (App\Mail\PurchaseConfirmationMail $mail) {
        $html = $mail->render();

        return $mail->hasTo($this->user->email) && str_contains($html, 'Martillo') && str_contains($html, '360,00')
            && str_contains($html, 'Recibimos tu compra');
    });
    expect($sale->fresh()->confirmation_sent_at)->not->toBeNull();

    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale));
    mercadoPagoNotice()->assertOk();
    Mail::assertSent(App\Mail\PurchaseConfirmationMail::class, 1);
});

it('TIE-19 el email menciona la factura si ya está autorizada y no incluye datos de otros clientes', function () {
    Mail::fake();
    autoInvoiceOn();
    fakeShopArca();
    $other = Customer::create(['business_name' => 'Cliente Ajeno SRL', 'dni' => '99999999', 'email' => 'ajeno@example.com', 'tax_status' => 'Consumidor Final']);
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect();

    Mail::assertSent(App\Mail\PurchaseConfirmationMail::class, function (App\Mail\PurchaseConfirmationMail $mail) use ($other) {
        $html = $mail->render();

        return str_contains($html, '76000000000001') && ! str_contains($html, $other->business_name) && ! str_contains($html, '99999999');
    });
});

it('TIE-19 no se manda el email si el cliente no tiene email', function () {
    Mail::fake();
    Customer::create(['user_id' => $this->user->id, 'business_name' => 'Sin Mail', 'dni' => '30111222', 'tax_status' => 'Consumidor Final']);
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    Mail::assertNothingSent();
    expect(Sale::sole())->payment_status->toBe(PaymentStatus::Paid)->confirmation_sent_at->toBeNull();
});

it('TIE-20 si el envío del email falla, el checkout responde bien y el cobro queda registrado', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp caído'));
    fakeMercadoPago('approved');
    fillCart();

    $this->post('/checkout/payment', $this->payload)->assertRedirect(route('checkout.success', ['payment_id' => 987]));

    $sale = Sale::sole();
    expect($sale)->payment_status->toBe(PaymentStatus::Paid)->confirmation_sent_at->toBeNull()
        ->and($sale->payments)->toHaveCount(1)
        ->and(Cart::query()->count())->toBe(0);
});

it('TIE-20 si el envío del email falla, el aviso de MercadoPago igual responde 200 y registra el cobro', function () {
    $sale = pendingEcommerceSale();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp caído'));
    webhookSecret();
    fakeMercadoPagoLookup(mercadoPagoPayment($sale));

    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'registered']);

    expect($sale->fresh())->payment_status->toBe(PaymentStatus::Paid)->confirmation_sent_at->toBeNull();
});

it('TIE-13 un segundo pago aprobado distinto de una venta ya cubierta se suma al crédito del cliente, una sola vez', function () {
    $sale = pendingEcommerceSale();
    webhookSecret();
    $creditBefore = (float) $sale->customer->fresh()->credit;

    fakeMercadoPagoLookup(mercadoPagoPayment($sale));
    mercadoPagoNotice()->assertOk()->assertJson(['status' => 'registered']);

    fakeMercadoPagoLookup([...mercadoPagoPayment($sale), 'id' => 988]);
    mercadoPagoNotice('988')->assertOk()->assertJson(['status' => 'credited']);
    mercadoPagoNotice('988')->assertOk()->assertJson(['status' => 'duplicate']);

    $sale->refresh();
    expect($sale->payments()->count())->toBe(1)
        ->and($sale->payment_status)->toBe(PaymentStatus::Paid)
        ->and((float) $sale->customer->fresh()->credit)->toBe($creditBefore + (float) $sale->total);
});
