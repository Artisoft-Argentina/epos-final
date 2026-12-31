<?php

use App\Enums\PaymentStatus;
use App\Enums\SaleCondition;
use App\Models\Delivery;
use App\Models\PointOfSale;
use App\Models\PriceList;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsBusiness;

/*
 * Casos de docs/casos-prueba/ventas.md que se prueban contra el servidor: lo
 * que la pantalla esconde también tiene que rechazarlo el backend.
 */

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct(stock: 10);
});

/**
 * Lo que envía el POS al confirmar una venta de un Martillo a $1.500.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function posSale(array $data = []): array
{
    return [
        'customer_id' => test()->customer->id,
        'items' => [['product_id' => test()->product->id, 'quantity' => 1, 'price' => 1500]],
        'price_list_id' => PriceList::query()->value('id'),
        'payment_method' => 'efectivo',
        'payment_amount' => 1500,
        'auto_payment' => true,
        'auto_delivery' => true,
        ...$data,
    ];
}

function balanceOf(Sale $sale): float
{
    return round((float) $sale->total - (float) $sale->payments()->sum('amount'), 2);
}

function pay(Sale $sale, float $amount): \Illuminate\Testing\TestResponse
{
    return test()->post(route('payments.store', $sale), [
        'amount' => $amount, 'payment_method' => 'transferencia', 'payment_date' => now()->toDateString(),
    ]);
}

function deliver(Sale $sale, int $quantity): \Illuminate\Testing\TestResponse
{
    return test()->post(route('deliveries.store', $sale), [
        'deliveries' => [['product_id' => test()->product->id, 'quantity' => $quantity, 'warehouse_id' => Warehouse::isDefault()->value('id')]],
        'delivery_date' => now()->toDateString(),
    ]);
}

/** Una venta de 3 sin entregar, hecha por otro vendedor del mismo punto de venta. */
function saleOfAnotherSeller(): Sale
{
    $other = User::factory()->create(['point_of_sale_id' => test()->seller->point_of_sale_id])->assignRole('vendedor');

    return test()->createSale($other, test()->customer, test()->product, 3, ['auto_delivery' => false]);
}

function deliveredExits(): int
{
    return StockMovement::query()->where('type', StockMovement::TYPE_DELIVERY_EXIT)->count();
}

/** Una venta cobrada en parte y después cancelada: el escenario que más pantallas cruza. */
function cancelledSale(float $paid = 500, array $data = []): Sale
{
    $sale = test()->createSale(test()->seller, test()->customer, test()->product, 1, ['payment_amount' => $paid, ...$data]);
    test()->patch(route('sales.cancel', $sale))->assertRedirect(route('sales.index'));

    return $sale->fresh();
}

// 1. Cobro y saldo pendiente

it('VEN-1.3 deja pendiente y a crédito una venta sin pago', function () {
    $this->post(route('sales.store'), posSale(['payment_amount' => 0, 'auto_payment' => false]))
        ->assertRedirect(route('sales.index'));

    $sale = Sale::query()->sole();
    expect($sale->payment_status)->toBe(PaymentStatus::Pending)
        ->and($sale->sale_condition)->toBe(SaleCondition::Credit)
        ->and($sale->payments()->count())->toBe(0);
});

it('VEN-1.4 baja el saldo exactamente lo pagado con un segundo pago que no salda', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500]);

    pay($sale, 300)->assertRedirect(route('sales.index'));

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and(balanceOf($sale))->toBe(700.0);
});

it('VEN-1.6 vuelve a parcial al eliminar un pago de una venta saldada', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1000]);
    pay($sale, 500);
    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    $this->delete(route('payments.destroy', $sale->payments()->latest('id')->first()))->assertRedirect(route('sales.index'));

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and(balanceOf($sale))->toBe(500.0);
});

it('VEN-1.7 vuelve a pendiente al eliminar el único pago', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500]);

    $this->delete(route('payments.destroy', $sale->payments()->sole()));

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Pending)
        ->and(balanceOf($sale))->toBe(1500.0);
});

it('VEN-1.9 rechaza un pago inicial mayor al total antes de crear la venta', function () {
    $this->post(route('sales.store'), posSale(['payment_amount' => 2000]))
        ->assertSessionHasErrors('payment_amount');

    expect(Sale::query()->count())->toBe(0)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('VEN-1.12 suma el recargo al total y al pago', function () {
    $this->post(route('sales.store'), posSale(['surcharge' => 150, 'payment_amount' => 1650]))
        ->assertRedirect(route('sales.index'));

    $sale = Sale::query()->sole();
    expect((float) $sale->total)->toBe(1650.0)
        ->and((float) $sale->payments()->sum('amount'))->toBe(1650.0)
        ->and($sale->payment_status)->toBe(PaymentStatus::Paid);
});

it('VEN-1.13 recalcula el total y el saldo al cambiar el descuento', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500]);

    $this->put(route('sales.update', $sale), ['surcharge' => 0, 'additional_discount' => 300])
        ->assertRedirect(route('sales.index'));

    expect((float) $sale->fresh()->total)->toBe(1200.0)
        ->and(balanceOf($sale->fresh()))->toBe(700.0)
        ->and($sale->fresh()->payment_status)->toBe(PaymentStatus::Partial);
});

it('VEN-1.14 no deja bajar el total por debajo de lo cobrado', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1500]);

    $this->put(route('sales.update', $sale), ['surcharge' => 0, 'additional_discount' => 300])
        ->assertSessionHas('error');

    expect((float) $sale->fresh()->total)->toBe(1500.0)
        ->and($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

// 2. Entregas y stock

it('VEN-2.1 entrega en el momento, descuenta el stock y registra la salida', function () {
    $this->post(route('sales.store'), posSale())->assertRedirect(route('sales.index'));

    expect(Delivery::query()->sole()->status)->toBe(Delivery::STATUS_DELIVERED)
        ->and($this->stockOf($this->product))->toBe(9)
        ->and(StockMovement::query()->where('type', StockMovement::TYPE_DELIVERY_EXIT)->sole()->quantity)->toBe(1);
});

it('VEN-2.4 no descuenta dos veces una entrega ya entregada', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    $delivery = $sale->deliveries()->sole();
    $warehouse = ['warehouse_id' => Warehouse::isDefault()->value('id')];

    $this->post(route('deliveries.mark-delivered', $delivery), $warehouse)->assertSessionHas('success');
    $this->post(route('deliveries.mark-delivered', $delivery), $warehouse)->assertSessionHas('error');

    expect($this->stockOf($this->product))->toBe(9)
        ->and(deliveredExits())->toBe(1);
});

it('VEN-2.5 no entrega más de lo vendido', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false]);

    $this->post(route('deliveries.store', $sale), [
        'deliveries' => [['product_id' => $this->product->id, 'quantity' => 3, 'warehouse_id' => Warehouse::isDefault()->value('id')]],
        'delivery_date' => now()->toDateString(),
    ])->assertSessionHas('error');

    expect($sale->deliveries()->where('status', Delivery::STATUS_DELIVERED)->count())->toBe(0)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('VEN-2.7 rechaza una salida que dejaría el stock negativo', function () {
    $stock = Stock::forProductInWarehouse($this->product->id, Warehouse::isDefault()->value('id'));
    $movements = StockMovement::query()->count();

    expect(fn () => app(StockMovementService::class)->record($stock, StockMovement::TYPE_ADJUSTMENT_EXIT, 11))
        ->toThrow(RuntimeException::class);

    expect(StockMovement::query()->count())->toBe($movements)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('VEN-2.8 entrega una parte y deja pendiente el resto', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);

    $this->post(route('deliveries.store', $sale), [
        'deliveries' => [['product_id' => $this->product->id, 'quantity' => 2, 'warehouse_id' => Warehouse::isDefault()->value('id')]],
        'delivery_date' => now()->toDateString(),
    ])->assertSessionHas('success');

    expect($this->stockOf($this->product))->toBe(8)
        ->and((int) $sale->deliveries()->where('status', Delivery::STATUS_PENDING)->sum('quantity'))->toBe(1);
});

it('VEN-2.10 no entrega una pendiente que ya salió en parte', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);
    $pending = $sale->deliveries()->sole();
    deliver($sale, 2)->assertSessionHas('success');
    $pending->refresh()->update(['quantity' => 3]);

    $this->post(route('deliveries.mark-delivered', $pending), ['warehouse_id' => Warehouse::isDefault()->value('id')])
        ->assertSessionHas('error');

    expect($this->stockOf($this->product))->toBe(8)
        ->and($pending->fresh()->status)->toBe(Delivery::STATUS_PENDING);
});

it('VEN-2.11 vuelve a dejar pendiente lo que se revierte', function (int $delivered) {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);
    deliver($sale, $delivered)->assertSessionHas('success');

    $this->delete(route('deliveries.destroy', $sale->deliveries()->delivered()->sole()))->assertSessionHas('success');

    expect($this->stockOf($this->product))->toBe(10)
        ->and($sale->deliveries()->delivered()->count())->toBe(0)
        ->and($sale->deliveries()->pending()->sole()->quantity)->toBe(3);
})->with(['una parte' => 2, 'todo' => 3]);

it('VEN-2.12 no confirma una cantidad distinta de la que se vio', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);
    $pending = $sale->deliveries()->sole();
    deliver($sale, 2)->assertSessionHas('success');

    $this->post(route('deliveries.mark-delivered', $pending), ['warehouse_id' => $pending->warehouse_id, 'quantity' => 3])
        ->assertSessionHas('error');
    expect($this->stockOf($this->product))->toBe(8);

    $this->post(route('deliveries.mark-delivered', $pending), ['warehouse_id' => $pending->warehouse_id, 'quantity' => 1])
        ->assertSessionHas('success');
    expect($this->stockOf($this->product))->toBe(7);
});

it('no repone la pendiente de una venta cancelada', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);
    deliver($sale, 2);
    $delivery = $sale->deliveries()->delivered()->sole();
    $this->patch(route('sales.cancel', $sale))->assertRedirect(route('sales.index'));

    $this->delete(route('deliveries.destroy', $delivery))->assertSessionHas('success');

    expect($this->stockOf($this->product))->toBe(10)
        ->and($sale->deliveries()->pending()->count())->toBe(0);
});

it('VEN-2.13 muestra al vendedor solo las entregas de sus ventas', function () {
    $own = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    saleOfAnotherSeller();
    $branch = PointOfSale::getDefault()->replicate()->fill(['name' => 'Sucursal', 'pos_number' => 99, 'is_default' => false]);
    $branch->save();
    $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false])
        ->update(['point_of_sale_id' => $branch->id]);
    $buyer = User::factory()->create()->assignRole('cliente');
    $this->createSale($buyer, $this->customer, $this->product, 1, ['sale_type' => 'ecommerce', 'point_of_sale_id' => $this->seller->point_of_sale_id]);

    $this->get(route('deliveries.index'))->assertInertia(fn (Assert $page) => $page
        ->has('deliveries.data', 1)
        ->where('deliveries.data.0.sale.id', $own->id));

    $this->signIn('admin');
    $this->get(route('deliveries.index'))->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 4));
});

it('VEN-2.14 no deja operar la entrega de una venta ajena', function (string $method, string $route, bool $onSale) {
    $sale = saleOfAnotherSeller();
    $delivery = $sale->deliveries()->sole();
    $warehouseId = Warehouse::isDefault()->value('id');
    $data = match ($route) {
        'deliveries.store' => ['deliveries' => [['product_id' => $this->product->id, 'quantity' => 1, 'warehouse_id' => $warehouseId]], 'delivery_date' => now()->toDateString()],
        'deliveries.mark-delivered', 'deliveries.update-warehouse' => ['warehouse_id' => $warehouseId],
        default => [],
    };
    $request = fn () => $this->call($method, route($route, $onSale ? $sale : $delivery), $data);

    $request()->assertForbidden();
    expect($this->stockOf($this->product))->toBe(10)
        ->and($sale->deliveries()->sole()->only('status', 'quantity'))->toBe($delivery->only('status', 'quantity'));

    $this->signIn('admin');
    expect($request()->status())->toBeIn([200, 302]);
})->with([
    'abrir el formulario' => ['GET', 'deliveries.create', true],
    'registrar' => ['POST', 'deliveries.store', true],
    'marcar entregada' => ['POST', 'deliveries.mark-delivered', false],
    'cancelar' => ['POST', 'deliveries.cancel', false],
    'cambiar de almacén' => ['PATCH', 'deliveries.update-warehouse', false],
    'eliminar' => ['DELETE', 'deliveries.destroy', false],
]);

it('deja al vendedor entregar la venta que convirtió de un presupuesto', function () {
    $this->post(route('quotes.store'), [
        'customer_id' => $this->customer->id,
        'products' => [['product_id' => $this->product->id, 'quantity' => 3, 'price' => 1500]],
    ])->assertSessionHasNoErrors();
    $this->post(route('quotes.convert-to-sale', Quote::query()->sole()));

    deliver(Sale::query()->sole(), 3)->assertSessionHas('success');

    expect($this->stockOf($this->product))->toBe(7);
});

it('completa una venta entregada en partes sin dejar pendientes', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);

    deliver($sale, 2);
    $this->post(route('deliveries.mark-delivered', $sale->deliveries()->pending()->sole()), ['warehouse_id' => Warehouse::isDefault()->value('id')])
        ->assertSessionHas('success');

    expect($this->stockOf($this->product))->toBe(7)
        ->and($sale->deliveries()->pending()->count())->toBe(0)
        ->and((int) $sale->deliveries()->delivered()->sum('quantity'))->toBe(3);
});

it('saca la pendiente cuando se registra la entrega de todo lo vendido', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);

    deliver($sale, 3)->assertSessionHas('success');

    expect($sale->deliveries()->sole()->status)->toBe(Delivery::STATUS_DELIVERED)
        ->and($this->stockOf($this->product))->toBe(7);
});

it('descuenta primero la pendiente del almacén desde el que se entrega', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 4, ['auto_delivery' => false]);
    $main = $sale->deliveries()->sole();
    $main->update(['quantity' => 2]);
    $branch = Warehouse::query()->create(['name' => 'Sucursal', 'code' => 'SUC', 'active' => true]);
    $other = $main->replicate()->fill(['warehouse_id' => $branch->id, 'delivery_date' => now()->subDay()]);
    $other->save();

    deliver($sale, 1)->assertSessionHas('success');

    expect($main->fresh()->quantity)->toBe(1)
        ->and($other->fresh()->quantity)->toBe(2);
});

// 3. Cancelación

it('VEN-3.2 cancela la entrega pendiente sin tocar el stock', function () {
    $sale = cancelledSale(0, ['auto_delivery' => false]);

    expect($sale->deliveries()->sole()->status)->toBe(Delivery::STATUS_CANCELLED)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('VEN-3.3 acredita exactamente lo cobrado en la venta cancelada', function () {
    $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1500]);
    $sale = cancelledSale(600);

    expect((float) $this->customer->fresh()->credit)->toBe(600.0)
        ->and($sale->payments()->count())->toBe(1);
});

it('VEN-3.4 no cambia el crédito al cancelar una venta sin pagos', function () {
    cancelledSale(0);

    expect((float) $this->customer->fresh()->credit)->toBe(0.0);
});

it('VEN-3.5 no acredita otra vez al cancelar dos veces', function () {
    $sale = cancelledSale(1500);

    $this->patch(route('sales.cancel', $sale))->assertSessionHas('error');

    expect((float) $this->customer->fresh()->credit)->toBe(1500.0);
});

it('VEN-3.6 no registra pagos en una venta cancelada', function () {
    $sale = cancelledSale(500);

    $this->get(route('payments.create', $sale))->assertRedirect(route('sales.index'))->assertSessionHas('error');
    pay($sale, 100)->assertRedirect(route('sales.index'))->assertSessionHas('error');

    expect($sale->payments()->count())->toBe(1);
});

it('VEN-3.7 no edita una venta cancelada', function () {
    $sale = cancelledSale(0);

    $this->get(route('sales.edit', $sale))->assertRedirect(route('sales.index'))->assertSessionHas('error');
    $this->put(route('sales.update', $sale), ['surcharge' => 100])->assertSessionHas('error');

    expect((float) $sale->fresh()->total)->toBe(1500.0);
});

it('VEN-3.8 no entrega una venta cancelada', function () {
    $sale = cancelledSale(0, ['auto_delivery' => false]);
    $warehouseId = Warehouse::isDefault()->value('id');

    $this->post(route('deliveries.store', $sale), [
        'deliveries' => [['product_id' => $this->product->id, 'quantity' => 1, 'warehouse_id' => $warehouseId]],
        'delivery_date' => now()->toDateString(),
    ])->assertSessionHas('error');
    $this->post(route('deliveries.mark-delivered', $sale->deliveries()->sole()), ['warehouse_id' => $warehouseId])
        ->assertSessionHas('error');

    expect($sale->deliveries()->where('status', Delivery::STATUS_DELIVERED)->count())->toBe(0)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('VEN-3.9 no elimina pagos de una venta cancelada', function () {
    $sale = cancelledSale(500);

    $this->delete(route('payments.destroy', $sale->payments()->sole()))->assertSessionHas('error');

    expect(SalePayment::query()->where('sale_id', $sale->id)->count())->toBe(1);
});

it('VEN-3.10 no cancela una venta autorizada en ARCA', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product);
    $sale->forceFill(['cae' => '75123456789012'])->save();

    $this->patch(route('sales.cancel', $sale))->assertSessionHas('error');

    expect($sale->fresh()->payment_status)->not->toBe(PaymentStatus::Cancelled)
        ->and($this->stockOf($this->product))->toBe(9);
});

it('VEN-3.11 deja la venta cancelada en la lista', function () {
    $sale = cancelledSale(500);

    $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page
        ->where('facturas.data.0.id', $sale->id)
        ->where('facturas.data.0.payment_status', PaymentStatus::Cancelled->value));
});

// 8. Ventas de otro vendedor

it('VEN-8.1 muestra al vendedor solo sus ventas', function () {
    $branch = PointOfSale::getDefault()->replicate()->fill(['name' => 'Sucursal', 'pos_number' => 99, 'is_default' => false]);
    $branch->save();
    $own = $this->createSale($this->seller, $this->customer, $this->product);
    $fromQuote = $this->createSale($this->seller, $this->customer, $this->product);
    $fromQuote->update(['point_of_sale_id' => null]);
    $this->createSale($this->seller, $this->customer, $this->product)->update(['point_of_sale_id' => $branch->id]);
    saleOfAnotherSeller();

    $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page
        ->where('facturas.data', fn ($sales) => $sales->pluck('id')->sort()->values()->all() === collect([$own->id, $fromQuote->id])->sort()->values()->all()));

    $this->signIn('admin');
    $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page->has('facturas.data', 4));
});

it('VEN-8.2 no deja operar una venta ajena', function (string $method, string $route, array $data = []) {
    $sale = saleOfAnotherSeller();
    $payment = SalePayment::query()->create([
        'sale_id' => $sale->id, 'amount' => 500, 'payment_method' => 'efectivo', 'payment_date' => now()->toDateString(), 'user_id' => $sale->user_id,
    ]);
    $request = fn () => $this->call($method, route($route, $route === 'payments.destroy' ? $payment : $sale), $data);
    $state = fn () => [$sale->fresh()->only('payment_status', 'surcharge', 'total', 'cae'), $sale->payments()->count(), $sale->deliveries()->pending()->count()];
    $before = $state();

    $request()->assertForbidden();
    expect($state())->toBe($before);

    if ($route !== 'afip.authorize') {
        $this->signIn('admin');
        expect($request()->status())->toBeIn([200, 302]);
    }
})->with([
    'abrir' => ['GET', 'sales.show'],
    'abrir la edición' => ['GET', 'sales.edit'],
    'editar' => ['PUT', 'sales.update', ['surcharge' => 100]],
    'cancelar' => ['PATCH', 'sales.cancel'],
    'bajar el PDF' => ['GET', 'sales.pdf'],
    'bajar el recibo' => ['GET', 'sales.receipt'],
    'abrir el cobro' => ['GET', 'payments.create'],
    'cobrar' => ['POST', 'payments.store', ['amount' => 100, 'payment_method' => 'efectivo', 'payment_date' => '2026-12-18']],
    'eliminar un pago' => ['DELETE', 'payments.destroy'],
    'autorizar en ARCA' => ['POST', 'afip.authorize'],
]);

it('VEN-8.3 enlaza desde la cuenta del cliente solo las ventas propias', function () {
    $own = $this->createSale($this->seller, $this->customer, $this->product);
    saleOfAnotherSeller();

    $this->get(route('customers.show', $this->customer))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_sales', 6000)
        ->where('movements', fn ($movements) => $movements->where('can_open', true)->pluck('sale_id')->all() === [$own->id]
            && $movements->where('can_open', false)->count() === 1));
});

// 5. Numeración

it('VEN-5.1 numera dos ventas seguidas con números correlativos', function () {
    $first = $this->createSale($this->seller, $this->customer, $this->product);
    $second = $this->createSale($this->seller, $this->customer, $this->product);

    expect($second->invoice_number)->toBe($first->invoice_number + 1)
        ->and(PointOfSale::getDefault()->next_invoice_number_b)->toBe($second->invoice_number + 1);
});

it('VEN-5.7 numera con el punto de venta que el administrador eligió', function () {
    $this->signIn('admin');
    $other = PointOfSale::query()->create([
        'name' => 'Sucursal', 'pos_number' => 7, 'warehouse_id' => Warehouse::isDefault()->value('id'),
        'next_invoice_number_a' => 1, 'next_invoice_number_b' => 40, 'next_invoice_number_c' => 1, 'active' => true,
    ]);

    $this->post(route('puntos-venta.set-active'), ['point_of_sale_id' => $other->id]);
    $this->post(route('sales.store'), posSale())->assertRedirect(route('sales.index'));

    expect(Sale::query()->sole())->point_of_sale_id->toBe($other->id)->pos_number->toBe(7)->invoice_number->toBe(40)
        ->and($other->fresh()->next_invoice_number_b)->toBe(41);
});

it('VEN-2.9 no toca el stock al cancelar, eliminar o cambiar de almacén una entrega pendiente', function (string $action) {
    $other = Warehouse::query()->create(['name' => 'Sucursal', 'code' => 'SUC', 'active' => true]);
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);
    $delivery = $sale->deliveries()->sole();

    match ($action) {
        'cancelar' => $this->post(route('deliveries.cancel', $delivery))->assertSessionHas('success'),
        'eliminar' => $this->delete(route('deliveries.destroy', $delivery))->assertSessionHas('success'),
        'cambiar de almacén' => $this->patch(route('deliveries.update-warehouse', $delivery), ['warehouse_id' => $other->id])->assertSessionHas('success'),
    };

    expect($this->stockOf($this->product))->toBe(10)
        ->and(deliveredExits())->toBe(0);

    match ($action) {
        'cancelar' => expect($delivery->fresh()->status)->toBe(Delivery::STATUS_CANCELLED),
        'eliminar' => expect(Delivery::find($delivery->id))->toBeNull(),
        'cambiar de almacén' => expect($delivery->fresh()->only('status', 'warehouse_id'))->toBe(['status' => Delivery::STATUS_PENDING, 'warehouse_id' => $other->id]),
    };
})->with(['cancelar', 'eliminar', 'cambiar de almacén']);

it('VEN-4.6b muestra en el inicio del vendedor que también es cliente el resumen sin la cancelada y con el crédito', function () {
    config(['inertia.ssr.enabled' => false]);
    $own = $this->createCustomer(['email' => $this->seller->email, 'user_id' => $this->seller->id]);
    $this->createSale($this->seller, $own, $this->product, 1, ['payment_amount' => 500]);
    $cancelled = $this->createSale($this->seller, $own, $this->product, 1, ['payment_amount' => 1500]);
    $this->patch(route('sales.cancel', $cancelled))->assertRedirect(route('sales.index'));

    $this->get(route('user.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.total_invoices', 1)
        ->where('summary.total_purchases', 1500)
        ->where('summary.total_paid', 500)
        ->where('summary.pending_balance', 1000)
        ->where('summary.credit', 1500)
        ->has('invoices', 2));
});

// 6. Repetir la misma operación (el servidor decide con el estado ya guardado)

it('VEN-6.1 no registra dos veces el mismo pago si el segundo lo sobrepasaría', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 0, 'auto_payment' => false]);

    pay($sale, 1500)->assertSessionMissing('error');
    pay($sale, 1500)->assertSessionHasErrors('amount');

    expect($sale->payments()->count())->toBe(1)
        ->and(balanceOf($sale))->toBe(0.0)
        ->and($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('VEN-6.2 rechaza el segundo de dos pagos que juntos superan el saldo', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500]);

    pay($sale, 600)->assertSessionMissing('error');
    pay($sale, 600)->assertSessionHasErrors('amount');

    expect((float) $sale->payments()->sum('amount'))->toBe(1100.0)
        ->and(balanceOf($sale))->toBe(400.0);
});

it('VEN-6.3 descuenta una sola vez si se registra dos veces la misma entrega', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);

    deliver($sale, 3)->assertSessionMissing('error');
    deliver($sale, 3)->assertSessionHas('error');

    expect($this->stockOf($this->product))->toBe(7)
        ->and(deliveredExits())->toBe(1);
});

it('VEN-6.4 vende la última unidad una sola vez', function () {
    $last = $this->createProduct(stock: 1, attributes: ['sku' => 'ULT-1']);
    $data = posSale(['items' => [['product_id' => $last->id, 'quantity' => 1, 'price' => 1500]]]);

    $this->post(route('sales.store'), $data)->assertSessionMissing('error');
    $this->post(route('sales.store'), $data)->assertSessionHas('error');

    expect(Sale::query()->count())->toBe(1)
        ->and($this->stockOf($last))->toBe(0)
        ->and(deliveredExits())->toBe(1);
});

it('VEN-6.5 no repite el número de comprobante entre ventas del mismo punto de venta', function () {
    $numbers = collect(range(1, 5))->map(fn () => $this->createSale($this->seller, $this->customer, $this->product)->invoice_number);

    expect($numbers->unique())->toHaveCount(5)
        ->and($numbers->sort()->values()->all())->toBe(range($numbers->min(), $numbers->min() + 4));
});
