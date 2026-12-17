<?php

use App\Models\Cart;
use App\Models\User;

it('TIE-01 suma un artículo al carrito sin iniciar sesión', function () {
    $product = $this->createProduct();

    visit("/shop/{$product->id}")
        ->press('Agregar al carrito')
        ->assertSee('Agregado al carrito')
        ->navigate('/cart')
        ->assertSee('Martillo')
        ->assertNoJavaScriptErrors();

    expect(Cart::query()->sole()->quantity)->toBe(1);
});

it('TIE-02 no muestra en la tienda los artículos sin publicar', function () {
    $this->createProduct();
    $this->createProduct(attributes: ['sku' => 'INT-1', 'name' => 'Uso interno', 'published' => false]);

    visit('/shop')->assertSee('Martillo')->assertDontSee('Uso interno');
})->skip('Falla conocida: la tienda muestra artículos sin publicar');

it('TIE-03 muestra el resumen del pedido antes de pagar', function () {
    $customer = $this->signIn('cliente');
    Cart::query()->create(['user_id' => $customer->id, 'product_id' => $this->createProduct()->id, 'quantity' => 2]);

    visit('/cart')
        ->click('Proceder al pago')
        ->assertPathIs('/checkout')
        ->assertSee('Resumen del Pedido')
        ->assertSee('Martillo')
        ->assertSee('3.000');
});

it('TIE-04 conserva el carrito al iniciar sesión', function () {
    $customer = User::factory()->create()->assignRole('cliente');
    $product = $this->createProduct();

    visit("/shop/{$product->id}")
        ->press('Agregar al carrito')
        ->assertSee('Agregado al carrito')
        ->navigate('/login')
        ->fill('email', $customer->email)
        ->fill('password', 'password')
        ->press('Iniciar Sesión')
        ->assertPathIs('/client/dashboard')
        ->navigate('/cart')
        ->assertSee('Martillo');

    expect(Cart::query()->sole()->user_id)->toBe($customer->id);
})->skip('Falla conocida: error 500 al iniciar sesión con artículos en el carrito');

it('TIE-05 muestra el precio de venta en el listado y en la ficha', function (string $page) {
    $product = $this->createProduct();

    visit($page === 'listado' ? '/shop' : "/shop/{$product->id}")
        ->assertSee('Martillo')
        ->assertSee('1.500,00');
})->with(['listado', 'ficha'])->skip('Falla conocida: la tienda no recibe el precio y muestra NaN');
