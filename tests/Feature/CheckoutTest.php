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
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\MovimientoService;
use Database\Seeders\InitSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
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
    app(MovimientoService::class)->registrar($stock->fresh(), StockMovement::TYPE_PURCHASE_ENTRY, $quantity);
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
