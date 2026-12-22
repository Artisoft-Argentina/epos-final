<?php

use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->signIn('admin');
    $this->product = $this->createProduct(stock: 10);
    $this->main = Warehouse::isDefault()->first();
    $this->branch = Warehouse::query()->create(['name' => 'Sucursal', 'code' => 'SUC', 'active' => true]);
});

/** Pide una transferencia de la cantidad indicada, del almacén principal a la sucursal. */
function requestTransfer(int $quantity): StockTransfer
{
    test()->post(route('transferencias.store'), [
        'origin_warehouse_id' => test()->main->id,
        'destination_warehouse_id' => test()->branch->id,
        'items' => [['product_id' => test()->product->id, 'quantity' => $quantity]],
    ])->assertSessionHasNoErrors();

    return StockTransfer::query()->latest('transfer_number')->firstOrFail();
}

function stockAt(Warehouse $warehouse): int
{
    return test()->stockOf(test()->product, $warehouse);
}

it('STK-08 rechaza despachar sin stock en el origen y no cambia nada', function () {
    $transfer = requestTransfer(20);

    $this->post(route('transferencias.dispatch', $transfer))->assertSessionHas('error');

    expect($transfer->fresh()->status)->toBe('draft')
        ->and(stockAt($this->main))->toBe(10);
});

it('STK-08 mueve el stock una sola vez aunque se despache o se reciba dos veces', function () {
    $transfer = requestTransfer(4);

    $this->post(route('transferencias.dispatch', $transfer))->assertSessionHas('success');
    $this->post(route('transferencias.dispatch', $transfer))->assertSessionHas('error');
    expect(stockAt($this->main))->toBe(6);

    $this->post(route('transferencias.receive', $transfer))->assertSessionHas('success');
    $this->post(route('transferencias.receive', $transfer))->assertSessionHas('error');
    expect(stockAt($this->branch))->toBe(4)
        ->and(stockAt($this->main))->toBe(6);
});

it('STK-08 rechaza los pasos que no corresponden al estado', function (string $route, string $status) {
    $transfer = requestTransfer(4);
    $transfer->update(['status' => $status]);

    $this->post(route($route, $transfer))->assertSessionHas('error');

    expect($transfer->fresh()->status)->toBe($status)
        ->and(stockAt($this->main))->toBe(10)
        ->and(stockAt($this->branch))->toBe(0);
})->with([
    'recibir una en borrador' => ['transferencias.receive', 'draft'],
    'despachar una recibida' => ['transferencias.dispatch', 'received'],
    'cancelar una recibida' => ['transferencias.cancel', 'received'],
    'cancelar una cancelada' => ['transferencias.cancel', 'cancelled'],
]);

it('STK-09 no deja recibir más de lo despachado', function () {
    $transfer = requestTransfer(4);
    $this->post(route('transferencias.dispatch', $transfer));
    $item = $transfer->items()->sole();

    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$item->id => 5]])
        ->assertSessionHas('error');

    expect($transfer->fresh()->status)->toBe('in_transit')
        ->and(stockAt($this->branch))->toBe(0);

    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$item->id => 3]])
        ->assertSessionHas('success');

    expect($transfer->fresh()->status)->toBe('received')
        ->and($item->fresh()->received_quantity)->toBe(3)
        ->and(stockAt($this->branch))->toBe(3);
});

it('STK-10 elimina una transferencia que no movió stock y rechaza una que sí', function () {
    $draft = requestTransfer(4);
    $this->delete(route('transferencias.destroy', $draft))->assertSessionHas('success');
    expect(StockTransfer::query()->whereKey($draft->id)->exists())->toBeFalse();

    $dispatched = requestTransfer(4);
    $this->post(route('transferencias.dispatch', $dispatched));
    $this->delete(route('transferencias.destroy', $dispatched))->assertSessionHas('error');
    expect(StockTransfer::query()->whereKey($dispatched->id)->exists())->toBeTrue();

    $this->post(route('transferencias.cancel', $dispatched));
    $this->delete(route('transferencias.destroy', $dispatched))->assertSessionHas('success');
    expect(StockTransfer::query()->whereKey($dispatched->id)->exists())->toBeFalse()
        ->and(stockAt($this->main))->toBe(10);
});

it('STK-11 recibir menos de lo despachado deja el faltante a la vista', function () {
    $transfer = requestTransfer(5);
    $this->post(route('transferencias.dispatch', $transfer));
    $item = $transfer->items()->sole();

    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$item->id => 3]])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'faltan 2'));

    $receipt = StockMovement::query()->where('type', StockMovement::TYPE_TRANSFER_IN)->sole();
    expect(stockAt($this->main))->toBe(5)
        ->and(stockAt($this->branch))->toBe(3)
        ->and($item->fresh()->received_quantity)->toBe(3)
        ->and($transfer->fresh()->missingUnits())->toBe(2)
        ->and($receipt->reason)->toContain('llegaron 3 de 5');
});

it('STK-11 recibir todo o no recibir nada de un artículo deja el stock del destino en lo recibido', function () {
    $transfer = requestTransfer(4);
    $this->post(route('transferencias.dispatch', $transfer));
    $item = $transfer->items()->sole();

    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$item->id => 0]])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'faltan 4'));

    expect(stockAt($this->branch))->toBe(0)
        ->and($transfer->fresh()->missingUnits())->toBe(4);

    $complete = requestTransfer(2);
    $this->post(route('transferencias.dispatch', $complete));
    $this->post(route('transferencias.receive', $complete))
        ->assertSessionHas('success', 'Transferencia recibida exitosamente.');

    expect($complete->fresh()->missingUnits())->toBe(0);
});

it('STK-12 el faltante de una recepción queda registrado como merma en el destino', function () {
    $transfer = requestTransfer(5);
    $this->post(route('transferencias.dispatch', $transfer));
    $item = $transfer->items()->sole();

    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$item->id => 3]]);

    $loss = StockMovement::query()->where('type', StockMovement::TYPE_ADJUSTMENT_EXIT)->sole();
    $destination = Stock::query()->where('warehouse_id', $this->branch->id)->sole();
    expect($loss->quantity)->toBe(2)
        ->and($loss->stock_id)->toBe($destination->id)
        ->and($loss->referenceable_id)->toBe($transfer->id)
        ->and($loss->reason)->toContain('Faltante (merma)')->toContain('se despacharon 5 y llegaron 3')
        ->and(stockAt($this->branch))->toBe(3)
        ->and(stockAt($this->main))->toBe(5)
        ->and($destination->fresh()->calculatedQuantity())->toBe(3);
});

it('STK-12 recibir todo lo despachado no registra merma', function () {
    $transfer = requestTransfer(4);
    $this->post(route('transferencias.dispatch', $transfer));

    $this->post(route('transferencias.receive', $transfer));

    expect(StockMovement::query()->where('type', StockMovement::TYPE_ADJUSTMENT_EXIT)->count())->toBe(0)
        ->and(stockAt($this->branch))->toBe(4);
});

it('STK-12 no recibir nada de un artículo registra todo como merma', function () {
    $transfer = requestTransfer(4);
    $this->post(route('transferencias.dispatch', $transfer));
    $item = $transfer->items()->sole();

    $this->post(route('transferencias.receive', $transfer), ['received_quantities' => [$item->id => 0]]);

    expect(StockMovement::query()->where('type', StockMovement::TYPE_ADJUSTMENT_EXIT)->sole()->quantity)->toBe(4)
        ->and(stockAt($this->branch))->toBe(0);
});
