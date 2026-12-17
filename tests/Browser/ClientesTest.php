<?php

use App\Models\Customer;

it('CLI-01 da de alta un cliente', function () {
    $this->signIn('vendedor');

    $page = visit('/customers/create')
        ->fill('business_name', 'Juan Pérez')
        ->fill('dni', '30111222');

    $this->pick($page, 'Seleccionar condición', 'Consumidor Final')
        ->press('Guardar Cliente')
        ->assertPathIs('/customers')
        ->assertSee('Juan Pérez');

    expect(Customer::query()->sole()->tax_status)->toBe('Consumidor Final');
});

it('CLI-02 muestra en la ficha del cliente lo que debe', function () {
    $seller = $this->signIn('vendedor');
    $customer = $this->createCustomer();
    $this->createSale($seller, $customer, $this->createProduct(), 2, ['payment_amount' => 1000]);

    visit("/customers/{$customer->id}")
        ->assertSee('Ferretería Sur')
        ->assertSee('2.000,00')
        ->assertNoJavaScriptErrors();
});
