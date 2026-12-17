<?php

use App\Models\StockTransfer;
use App\Models\Warehouse;

beforeEach(function () {
    $this->signIn('admin');
    $this->product = $this->createProduct(stock: 10);
});

it('STK-01 ajusta el stock a mano y pide el motivo', function () {
    $page = visit('/inventarios')
        ->click('[aria-label="Ajuste manual"]')
        ->fill('adjust-quantity', '4')
        ->press('Aplicar ajuste')
        ->assertSee('El motivo es obligatorio.');
    expect($this->stockOf($this->product))->toBe(10);

    $page->fill('adjust-reason', 'Recuento')
        ->press('Aplicar ajuste')
        ->assertDontSee('Ajuste manual —')
        ->assertSee('14');
    expect($this->stockOf($this->product))->toBe(14);
});

it('STK-02 pasa mercadería de un almacén a otro', function () {
    $branch = Warehouse::query()->create(['name' => 'Sucursal', 'code' => 'SUC', 'active' => true]);

    $page = $this->pick(visit('/transferencias/create'), 'Seleccionar', 'Principal');
    $page = $this->pick($page, 'Seleccionar', 'Sucursal')
        ->fill('[placeholder^="Buscar por nombre"]', 'Mart')
        ->click('Martillo')
        ->fill('[type="number"][max="10"]', '4')
        ->click('[type="submit"]')
        ->assertSee('Despachar');
    expect($this->stockOf($this->product))->toBe(10);

    $page->script('window.confirm = () => true');
    $page->press('Despachar')->assertSee('Confirmar Recepción');
    expect($this->stockOf($this->product))->toBe(6)
        ->and($this->stockOf($this->product, $branch))->toBe(0);

    $page->press('Confirmar Recepción')->assertDontSee('Confirmar Recepción');
    expect($this->stockOf($this->product, $branch))->toBe(4)
        ->and(StockTransfer::query()->sole()->status)->toBe('received');
});
