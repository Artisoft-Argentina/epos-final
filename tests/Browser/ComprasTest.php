<?php

use App\Models\Order;
use App\Models\Supplier;

beforeEach(function () {
    $this->signIn('admin');
    $this->supplier = Supplier::query()->create(['business_name' => 'Proveedor Norte', 'tax_id' => '30500000003', 'address' => 'Calle 1', 'phone' => '3764000000', 'active' => true]);
    $this->product = $this->createProduct(stock: 10, attributes: ['supplier_id' => $this->supplier->id]);
});

it('COM-01 carga una orden de compra', function () {
    $page = visit('/orders/create')
        ->fill('pos_number', '1')
        ->fill('order_number', '25');
    $page = $this->pick($page, 'Seleccionar proveedor', 'Proveedor Norte');
    $this->pick($page, 'Seleccionar artículo', 'Martillo')
        ->fill('[step="0.01"]', '900')
        ->click('[type="submit"]')
        ->assertPathIs('/orders')
        ->assertSee('Proveedor Norte');

    expect((float) Order::query()->sole()->total)->toBe(900.0)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('COM-02 ingresa al stock la mercadería de una orden, una sola vez', function () {
    $order = Order::query()->create([
        'pos_number' => 1, 'order_number' => 25, 'date' => now(), 'surcharge' => 0, 'discount' => 0, 'subtotal' => 4500,
        'total' => 4500, 'supplier_id' => $this->supplier->id, 'user_id' => auth()->id(),
    ]);
    $order->products()->create([
        'sku' => 'MAR-1', 'name' => 'Martillo', 'unit' => 'Unidad', 'quantity' => 5, 'discount' => 0,
        'tax_rate' => 21, 'unit_price' => 900, 'subtotal' => 4500, 'product_id' => $this->product->id,
    ]);

    visit("/orders/{$order->id}")
        ->press('Convertir a Inventario')
        ->assertSee('Convertido a inventario')
        ->assertDontSee('Convertir a Inventario');

    expect($this->stockOf($this->product))->toBe(15);
});
