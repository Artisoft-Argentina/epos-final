<?php

use App\Models\Order;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->admin = $this->signIn('admin');
    $this->supplier = Supplier::query()->create(['business_name' => 'Proveedor Norte', 'tax_id' => '30500000003', 'address' => 'Calle 1', 'phone' => '3764000000', 'active' => true]);
    $this->product = $this->createProduct(stock: 10, attributes: ['supplier_id' => $this->supplier->id]);
    $this->main = Warehouse::isDefault()->first();
    $this->branch = Warehouse::query()->create(['name' => 'Sucursal', 'code' => 'SUC', 'active' => true]);
});

/** @return array<int, string> Las acciones de un módulo, de la más vieja a la más nueva. */
function actionsOf(string $module): array
{
    return Activity::query()->where('log_name', $module)->orderBy('id')->pluck('description')->all();
}

function lastLog(string $module): Activity
{
    return Activity::query()->where('log_name', $module)->latest('id')->firstOrFail();
}

/** @return array<string, mixed> */
function purchaseForm(int $number): array
{
    return [
        'pos_number' => 1, 'order_number' => $number, 'date' => now()->toDateString(), 'supplier_id' => test()->supplier->id,
        'detalles' => [['articulo_id' => test()->product->id, 'quantity' => 2, 'unit_price' => 1000]],
    ];
}

function requestTransferForLog(int $quantity): StockTransfer
{
    test()->post(route('transferencias.store'), [
        'origin_warehouse_id' => test()->main->id,
        'destination_warehouse_id' => test()->branch->id,
        'items' => [['product_id' => test()->product->id, 'quantity' => $quantity]],
    ])->assertSessionHasNoErrors();

    return StockTransfer::query()->latest('transfer_number')->firstOrFail();
}

function pendingSale(int $quantity = 3): Sale
{
    return test()->createSale(test()->admin, test()->createCustomer(), test()->product, $quantity, ['auto_delivery' => false]);
}

it('ADM-32 registra el alta, la edición, la recepción y la baja de una orden de compra', function () {
    $this->post(route('orders.store'), purchaseForm(25))->assertSessionHasNoErrors();
    $order = Order::query()->sole();
    $created = lastLog('compras');

    expect($created->description)->toBe('created')
        ->and($created->causer_id)->toBe($this->admin->id)
        ->and($created->subject_id)->toBe($order->id)
        ->and($created->properties['label'])->toBe('0001-00000025');

    $this->put(route('orders.update', $order), purchaseForm(25))->assertSessionHasNoErrors();
    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('success');

    expect(actionsOf('compras'))->toBe(['created', 'updated', 'received']);

    $this->post(route('orders.store'), purchaseForm(26));
    $other = Order::query()->where('order_number', 26)->firstOrFail();
    $this->delete(route('orders.destroy', $other))->assertSessionHasNoErrors();

    expect(lastLog('compras')->description)->toBe('deleted');
});

it('ADM-32 no registra nada cuando se rechaza la acción sobre una orden ya recibida', function () {
    $this->post(route('orders.store'), purchaseForm(25));
    $order = Order::query()->sole();
    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('success');
    $before = Activity::query()->count();

    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('error');
    $this->put(route('orders.update', $order), purchaseForm(25))->assertSessionHas('error');
    $this->delete(route('orders.destroy', $order))->assertSessionHas('error');

    expect(Activity::query()->count())->toBe($before);
});

it('ADM-33 registra el alta, el despacho, la recepción con faltante y la baja de una transferencia', function () {
    $transfer = requestTransferForLog(4);
    $this->post(route('transferencias.dispatch', $transfer))->assertSessionHas('success');
    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$transfer->items()->value('id') => 3]])->assertSessionHas('success');

    $log = lastLog('transferencias');

    expect(actionsOf('transferencias'))->toBe(['created', 'dispatched', 'received'])
        ->and($log->causer_id)->toBe($this->admin->id)
        ->and($log->subject_id)->toBe($transfer->id)
        ->and($log->properties['label'])->toBe((string) $transfer->transfer_number)
        ->and($log->properties['missing'])->toBe(1);

    $cancelled = requestTransferForLog(2);
    $this->post(route('transferencias.cancel', $cancelled))->assertSessionHas('success');
    $this->delete(route('transferencias.destroy', $cancelled))->assertSessionHas('success');

    expect(array_slice(actionsOf('transferencias'), -3))->toBe(['created', 'cancelled', 'deleted']);
});

it('ADM-33 no registra nada cuando la transferencia se rechaza', function () {
    $transfer = requestTransferForLog(20);
    $before = Activity::query()->count();

    $this->post(route('transferencias.dispatch', $transfer))->assertSessionHas('error');

    expect(Activity::query()->count())->toBe($before);
});

it('ADM-34 registra el alta, la entrega completada, la cancelación y la baja de las entregas', function () {
    $sale = pendingSale();
    $pending = $sale->deliveries()->sole();

    $this->post(route('deliveries.mark-delivered', $pending), ['warehouse_id' => $this->main->id])->assertSessionHas('success');
    $delivered = lastLog('entregas');

    expect($delivered->description)->toBe('delivered')
        ->and($delivered->causer_id)->toBe($this->admin->id)
        ->and($delivered->subject_id)->toBe($pending->id)
        ->and($delivered->properties['sale'])->toBe($sale->pos_number.'-'.$sale->invoice_number);

    $second = pendingSale(2);
    $this->post(route('deliveries.store', $second), [
        'deliveries' => [['product_id' => $this->product->id, 'quantity' => 1, 'warehouse_id' => $this->main->id]],
        'delivery_date' => now()->toDateString(),
    ])->assertSessionHas('success');
    expect(lastLog('entregas')->description)->toBe('created')
        ->and(lastLog('entregas')->properties['items'])->toBe(1);

    $third = pendingSale(1)->deliveries()->sole();
    $this->post(route('deliveries.cancel', $third))->assertSessionHas('success');
    expect(lastLog('entregas')->description)->toBe('cancelled');

    $this->delete(route('deliveries.destroy', $pending->fresh()))->assertSessionHas('success');
    expect(lastLog('entregas')->description)->toBe('deleted');
});

it('ADM-34 no registra nada cuando se rechaza completar una entrega ya entregada', function () {
    $pending = pendingSale()->deliveries()->sole();
    $this->post(route('deliveries.mark-delivered', $pending), ['warehouse_id' => $this->main->id])->assertSessionHas('success');
    $before = Activity::query()->count();

    $this->post(route('deliveries.mark-delivered', $pending), ['warehouse_id' => $this->main->id])->assertSessionHas('error');
    $this->post(route('deliveries.cancel', $pending))->assertSessionHas('error');

    expect(Activity::query()->count())->toBe($before);
});
