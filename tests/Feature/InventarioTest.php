<?php

use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
    $this->admin = $this->signIn('admin');
    $this->product = $this->createProduct(stock: 10);
    $this->main = Warehouse::isDefault()->first();
    $this->branch = Warehouse::query()->create(['name' => 'Sucursal', 'code' => 'SUC', 'active' => true]);
});

function mainStock(): Stock
{
    return Stock::query()->where('product_id', test()->product->id)->where('warehouse_id', test()->main->id)->firstOrFail();
}

function transferTo(int $quantity): StockTransfer
{
    test()->post(route('transferencias.store'), [
        'origin_warehouse_id' => test()->main->id,
        'destination_warehouse_id' => test()->branch->id,
        'items' => [['product_id' => test()->product->id, 'quantity' => $quantity]],
    ])->assertSessionHasNoErrors();

    return StockTransfer::query()->latest('created_at')->firstOrFail();
}

it('STK-03 cancelar una transferencia ya despachada devuelve el stock al origen', function () {
    $transfer = transferTo(4);
    $this->post(route('transferencias.dispatch', $transfer));
    expect($this->stockOf($this->product, $this->main))->toBe(6);

    $this->post(route('transferencias.cancel', $transfer))->assertSessionHas('success');

    expect($transfer->fresh()->status)->toBe('cancelled')
        ->and($this->stockOf($this->product, $this->main))->toBe(10)
        ->and($this->stockOf($this->product, $this->branch))->toBe(0);
});

it('STK-03 cancelar un borrador no mueve stock y la cancelada no se cancela de nuevo', function () {
    $transfer = transferTo(4);

    $this->post(route('transferencias.cancel', $transfer))->assertSessionHas('success');
    $this->post(route('transferencias.cancel', $transfer))->assertSessionHas('error');

    expect($this->stockOf($this->product, $this->main))->toBe(10);
});

it('STK-03 el vendedor no puede cancelar transferencias', function () {
    $transfer = transferTo(4);
    $this->signIn('vendedor');

    $this->post(route('transferencias.cancel', $transfer))->assertForbidden();
});

it('STK-04 el historial junta los movimientos de todos los almacenes y suma el stock real', function () {
    $this->post(route('transferencias.dispatch', $transfer = transferTo(4)));
    $this->post(route('transferencias.receive', $transfer));
    $props = AssertableInertia::fromTestResponse($this->get(route('products.movements', $this->product))->assertOk())->toArray()['props'];

    $types = collect($props['movements']['data'])->pluck('type');
    expect($types)->toContain(StockMovement::TYPE_TRANSFER_OUT, StockMovement::TYPE_TRANSFER_IN)
        ->and($props['calculatedStock'])->toBe(10)
        ->and($props['stock']['quantity'])->toBe(10);
});

it('STK-04 un artículo sin stock se ve con historial vacío', function () {
    $empty = $this->createProduct(stock: 0, attributes: ['name' => 'Sin stock', 'sku' => 'SIN-1']);
    $props = AssertableInertia::fromTestResponse($this->get(route('products.movements', $empty))->assertOk())->toArray()['props'];

    expect($props['movements']['data'])->toBeEmpty()->and($props['calculatedStock'])->toBe(0);
});

it('STK-06 cargar stock inicial deja el movimiento con quien lo hizo', function () {
    $other = $this->createProduct(stock: 0, attributes: ['name' => 'Otro', 'sku' => 'OTR-1']);

    $this->post(route('inventarios.store'), ['product_id' => $other->id, 'quantity' => 7, 'warehouse_id' => $this->branch->id])
        ->assertRedirect(route('inventarios.index'));

    $movement = StockMovement::query()->where('type', StockMovement::TYPE_ADJUSTMENT_ENTRY)->latest('created_at')->first();
    expect($this->stockOf($other, $this->branch))->toBe(7)->and($movement->user_id)->toBe($this->admin->id);
});

it('STK-06 editar la cantidad registra la diferencia como ajuste', function () {
    $stock = mainStock();

    $this->put(route('inventarios.update', $stock), ['product_id' => $this->product->id, 'quantity' => 7])->assertRedirect();

    $movement = StockMovement::query()->where('stock_id', $stock->id)->where('type', StockMovement::TYPE_ADJUSTMENT_EXIT)->sole();
    expect($stock->fresh()->quantity)->toBe(7)->and($movement->quantity)->toBe(3)->and($movement->user_id)->toBe($this->admin->id);
});

it('STK-06 editar un registro no le cambia el artículo', function () {
    $stock = mainStock();
    $other = $this->createProduct(stock: 2, attributes: ['name' => 'Otro', 'sku' => 'OTR-1']);

    $this->put(route('inventarios.update', $stock), ['product_id' => $other->id, 'quantity' => 10])->assertRedirect();

    expect($stock->fresh()->product_id)->toBe($this->product->id);
});

it('STK-06 no se elimina un registro que todavía tiene stock', function () {
    $stock = mainStock();

    $this->delete(route('inventarios.destroy', $stock))->assertSessionHas('error');

    expect(Stock::query()->whereKey($stock->id)->exists())->toBeTrue()->and($stock->fresh()->quantity)->toBe(10);
});

it('STK-06 elimina un registro sin stock', function () {
    $stock = mainStock();
    $this->post(route('inventarios.adjust', $stock), ['quantity' => -10, 'reason' => 'Rotura total']);

    $this->delete(route('inventarios.destroy', $stock))->assertSessionHas('success');

    expect(Stock::query()->whereKey($stock->id)->exists())->toBeFalse();
});

it('STK-06 abrir un registro de stock lleva a los movimientos del artículo', function () {
    $this->get(route('inventarios.show', mainStock()))->assertRedirect(route('products.movements', $this->product));
});

it('STK-07 crea un almacén y rechaza un código repetido', function () {
    $this->post(route('almacenes.store'), ['name' => 'Depósito', 'code' => 'DEP'])->assertRedirect(route('almacenes.index'));
    $this->post(route('almacenes.store'), ['name' => 'Otro', 'code' => 'DEP'])->assertSessionHasErrors('code');

    expect(Warehouse::query()->where('code', 'DEP')->count())->toBe(1);
});

it('STK-07 al marcar otro almacén como principal el anterior deja de serlo', function () {
    $this->put(route('almacenes.update', $this->branch), ['name' => 'Sucursal', 'code' => 'SUC', 'is_default' => true])->assertRedirect();

    expect($this->branch->fresh()->is_default)->toBeTrue()->and($this->main->fresh()->is_default)->toBeFalse()
        ->and(Warehouse::query()->where('is_default', true)->count())->toBe(1);
});

it('STK-07 no se deja sin almacén principal ni se lo desactiva', function () {
    $this->put(route('almacenes.update', $this->main), ['name' => 'Principal', 'code' => $this->main->code, 'is_default' => false])
        ->assertSessionHas('error');
    $this->put(route('almacenes.update', $this->main), ['name' => 'Principal', 'code' => $this->main->code, 'is_default' => true, 'active' => false])
        ->assertSessionHas('error');

    expect($this->main->fresh()->is_default)->toBeTrue()->and($this->main->fresh()->active)->toBeTrue();
});

it('STK-07 no se elimina el almacén principal ni uno con stock, pero sí uno vacío', function () {
    $this->delete(route('almacenes.destroy', $this->main))->assertSessionHas('error');

    $transfer = transferTo(4);
    $this->post(route('transferencias.dispatch', $transfer));
    $this->post(route('transferencias.receive', $transfer));
    $this->delete(route('almacenes.destroy', $this->branch))->assertSessionHas('error');
    expect(Warehouse::query()->whereKey($this->branch->id)->exists())->toBeTrue();

    $empty = Warehouse::query()->create(['name' => 'Vacío', 'code' => 'VAC', 'active' => true]);
    $this->delete(route('almacenes.destroy', $empty))->assertSessionHas('success');
    expect(Warehouse::query()->whereKey($empty->id)->exists())->toBeFalse();
});

it('STK-07 abrir un almacén lleva a su edición', function () {
    $this->get(route('almacenes.show', $this->branch))->assertRedirect(route('almacenes.edit', $this->branch));
});

function driftStock(int $quantity): Stock
{
    $stock = mainStock();
    $stock->update(['quantity' => $quantity]);

    return $stock->refresh();
}

it('STK-05 concilia una cantidad menor que la de los movimientos con un ingreso por la diferencia', function () {
    $stock = driftStock(7);

    $this->post(route('inventarios.reconcile', $stock))->assertSessionHas('success');

    $movement = $stock->movements()->where('type', StockMovement::TYPE_RECONCILIATION_ENTRY)->sole();
    expect($stock->refresh()->quantity)->toBe(10)
        ->and($movement->quantity)->toBe(3)
        ->and($stock->calculatedQuantity())->toBe(10);
});

it('STK-05 concilia una cantidad mayor que la de los movimientos con un egreso por la diferencia', function () {
    $stock = driftStock(14);

    $this->post(route('inventarios.reconcile', $stock))->assertSessionHas('success');

    expect($stock->refresh()->quantity)->toBe(10)
        ->and($stock->movements()->where('type', StockMovement::TYPE_RECONCILIATION_EXIT)->sole()->quantity)->toBe(4);
});

it('STK-05 si ya coincide avisa y no registra nada, también al repetirlo', function () {
    $stock = driftStock(8);
    $this->post(route('inventarios.reconcile', $stock))->assertSessionHas('success');
    $count = $stock->movements()->count();

    $this->post(route('inventarios.reconcile', $stock))->assertSessionHas('info');

    expect($stock->movements()->count())->toBe($count)->and($stock->refresh()->quantity)->toBe(10);
});

it('STK-05 conciliar todo arregla solo las filas que lo necesitan y dice cuántas', function () {
    driftStock(3);
    $second = $this->createProduct(5, 1500, ['sku' => 'SER-1', 'name' => 'Serrucho']);
    $third = $this->createProduct(5, 1500, ['sku' => 'LIM-1', 'name' => 'Lima']);
    Stock::query()->where('product_id', $second->id)->update(['quantity' => 9]);

    $this->post(route('inventarios.reconcile-all'))->assertSessionHas('success', 'Se conciliaron 2 inventario(s) exitosamente.');

    expect(Stock::query()->where('product_id', $this->product->id)->value('quantity'))->toBe(10)
        ->and(Stock::query()->where('product_id', $second->id)->value('quantity'))->toBe(5)
        ->and(StockMovement::query()->whereIn('type', [StockMovement::TYPE_RECONCILIATION_ENTRY, StockMovement::TYPE_RECONCILIATION_EXIT])->count())->toBe(2)
        ->and(Stock::query()->where('product_id', $third->id)->first()->movements()->count())->toBe(1);

    $this->post(route('inventarios.reconcile-all'))->assertSessionHas('success', 'Se conciliaron 0 inventario(s) exitosamente.');
});

it('STK-05 no deja el stock en negativo si los movimientos suman menos que cero', function () {
    $stock = mainStock();
    StockMovement::query()->create([
        'stock_id' => $stock->id, 'user_id' => $this->admin->id, 'type' => StockMovement::TYPE_DELIVERY_EXIT,
        'quantity' => 15, 'date' => now()->toDateString(),
    ]);
    $stock->update(['quantity' => 3]);

    $this->post(route('inventarios.reconcile', $stock))->assertSessionHas('error');
    $this->post(route('inventarios.reconcile-all'))->assertSessionHas('error');

    expect($stock->refresh()->quantity)->toBe(3)
        ->and($stock->movements()->whereIn('type', [StockMovement::TYPE_RECONCILIATION_ENTRY, StockMovement::TYPE_RECONCILIATION_EXIT])->count())->toBe(0);
});

it('STK-05 el vendedor no concilia', function () {
    $stock = driftStock(7);
    $this->signIn('vendedor');

    $this->post(route('inventarios.reconcile', $stock))->assertForbidden();
    $this->post(route('inventarios.reconcile-all'))->assertForbidden();

    expect($stock->refresh()->quantity)->toBe(7);
});

it('STK-06 las pantallas de stock reciben el listado, los artículos y el registro a editar', function () {
    $stock = mainStock();

    $this->get(route('inventarios.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Stocks/Index')->has('stocks'));
    $this->get(route('inventarios.create'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Stocks/Create')->has('products'));
    $this->get(route('inventarios.edit', $stock))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Stocks/Edit')->where('stock.id', $stock->id)->has('products'));
});
