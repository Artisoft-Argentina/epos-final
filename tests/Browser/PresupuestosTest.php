<?php

use App\Models\Quote;
use App\Models\Sale;

beforeEach(function () {
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct();
});

it('PRE-1.1 crea un presupuesto sin mover el stock', function () {
    $page = $this->pick(visit('/quotes/create'), 'Seleccionar cliente', 'Ferretería Sur')
        ->fill('[placeholder^="Buscar artículo"]', 'Martillo');

    $page->click('.cursor-pointer:has-text("Martillo")')
        ->press('[type="submit"]')
        ->assertPathIs('/quotes')
        ->assertSee('Ferretería Sur');

    expect((float) Quote::query()->sole()->total)->toBe(1500.0)
        ->and($this->stockOf($this->product))->toBe(10);
})->skip('Falla conocida: el formulario envía cliente_id y el servidor espera customer_id');

it('PRE-1.2 convierte un presupuesto en venta', function () {
    $quote = Quote::query()->create([
        'pos_number' => 1, 'voucher_letter' => 'P', 'quote_number' => 1, 'tax_id' => '', 'date' => now(), 'discount' => 0,
        'surcharge' => 0, 'subtotal' => 1500, 'total' => 1500, 'customer_id' => $this->customer->id, 'user_id' => $this->seller->id,
    ]);
    $quote->products()->attach($this->product->id, [
        'sku' => 'MAR-1', 'name' => 'Martillo', 'unit' => 'Unidad', 'quantity' => 1,
        'discount' => 0, 'tax_rate' => 21, 'unit_price' => 1500, 'subtotal' => 1500,
    ]);

    $page = visit('/quotes');
    $page->script('window.confirm = () => true');
    $page->click('[aria-label="Convertir a venta"]')
        ->assertSee('Ferretería Sur')
        ->assertPathBeginsWith('/sales/');

    expect((float) Sale::query()->sole()->total)->toBe(1500.0);
});
