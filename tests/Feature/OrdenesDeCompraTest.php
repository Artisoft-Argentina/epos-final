<?php

use App\Models\Order;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->signIn('admin');
    $this->supplier = Supplier::query()->create(['business_name' => 'Proveedor Norte', 'tax_id' => '30500000003', 'address' => 'Calle 1', 'phone' => '3764000000', 'active' => true]);
    $this->product = $this->createProduct(stock: 10, attributes: ['supplier_id' => $this->supplier->id]);
});

/** Una orden de $4.500 con 5 martillos y, opcionalmente, otras líneas del mismo artículo. */
function purchaseOrder(int $lines = 1): Order
{
    $order = Order::query()->create([
        'pos_number' => 1, 'order_number' => 25, 'date' => now(), 'surcharge' => 0, 'discount' => 0, 'subtotal' => 4500,
        'total' => 4500, 'supplier_id' => test()->supplier->id, 'user_id' => auth()->id(),
    ]);
    foreach (range(1, $lines) as $ignored) {
        $order->products()->create([
            'sku' => 'MAR-1', 'name' => 'Martillo', 'unit' => 'Unidad', 'quantity' => 5, 'discount' => 0,
            'tax_rate' => 21, 'unit_price' => 900, 'subtotal' => 4500, 'product_id' => test()->product->id,
        ]);
    }

    return $order;
}

/** @return array<string, mixed> */
function orderForm(Order $order): array
{
    return [
        'pos_number' => 1, 'order_number' => 26, 'date' => now()->toDateString(), 'supplier_id' => $order->supplier_id,
        'details' => [['product_id' => test()->product->id, 'quantity' => 2, 'unit_price' => 1000]],
    ];
}

it('COM-03 edita y elimina una orden que todavía no se ingresó', function () {
    $order = purchaseOrder();

    $this->put(route('orders.update', $order), orderForm($order))->assertRedirect(route('orders.show', $order));
    expect((float) $order->fresh()->total)->toBe(2000.0);

    $this->delete(route('orders.destroy', $order))->assertRedirect(route('orders.index'));
    expect(Order::query()->count())->toBe(0);
});

it('COM-03 no deja editar ni eliminar una orden ya ingresada', function () {
    $order = purchaseOrder();
    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('success');

    $this->put(route('orders.update', $order), orderForm($order))->assertSessionHas('error');
    $this->delete(route('orders.destroy', $order))->assertSessionHas('error');

    expect(Order::query()->count())->toBe(1)
        ->and((float) $order->fresh()->total)->toBe(4500.0)
        ->and($order->products()->sole()->quantity)->toBe(5)
        ->and($this->stockOf($this->product))->toBe(15);
});

it('COM-06 ingresa la orden una sola vez aunque se envíe dos veces', function () {
    $order = purchaseOrder();

    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('success');
    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('error');

    expect($this->stockOf($this->product))->toBe(15)
        ->and(StockMovement::query()->where('referenceable_id', $order->id)->count())->toBe(1);
});

it('COM-06 no deja ningún artículo ingresado si falla a mitad de camino', function () {
    $order = purchaseOrder(lines: 2);
    $before = StockMovement::query()->count();

    $this->app->instance(StockMovementService::class, new class extends StockMovementService
    {
        public int $calls = 0;

        public function record(...$arguments): StockMovement
        {
            if (++$this->calls === 2) {
                throw new RuntimeException('Falla simulada en la segunda línea');
            }

            return parent::record(...$arguments);
        }
    });

    $this->post(route('orders.convert-inventory', $order))->assertSessionHas('error', 'Falla simulada en la segunda línea');

    expect($this->stockOf($this->product))->toBe(10)
        ->and(StockMovement::query()->count())->toBe($before)
        ->and($order->fresh()->converted_to_inventory)->toBeFalse();
});
