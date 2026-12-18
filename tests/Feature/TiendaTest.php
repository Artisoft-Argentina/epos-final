<?php

use App\Models\Cart;
use App\Models\PriceList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
});

it('no abre ni deja comprar un artículo sin publicar', function () {
    $hidden = $this->createProduct(attributes: ['sku' => 'INT-1', 'name' => 'Uso interno', 'published' => false]);

    $this->get(route('shop.show', $hidden))->assertNotFound();
    $this->post(route('cart.add', $hidden), ['quantity' => 1])->assertNotFound();

    expect(Cart::query()->count())->toBe(0);
});

it('muestra el precio de la lista de la tienda sin mandar las demás listas', function () {
    $product = $this->createProduct(price: 1500);
    PriceList::query()->update(['default_ecommerce' => false]);
    PriceList::query()->create(['name' => 'Tienda', 'default_ecommerce' => true])
        ->products()->attach($product->id, ['price' => 1800, 'is_manual' => false]);

    $this->get(route('shop.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('articulos.data.0.price', 1800)
            ->missing('articulos.data.0.price_lists'));

    $this->get(route('shop.show', $product))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('articulo.price', 1800)
            ->missing('articulo.price_lists'));
});

it('suma las cantidades al pasar el carrito del visitante a un cliente que ya tenía el artículo', function () {
    $customer = User::factory()->create()->assignRole('cliente');
    $product = $this->createProduct();
    Cart::query()->create(['user_id' => $customer->id, 'product_id' => $product->id, 'quantity' => 1]);
    Cart::query()->create(['session_id' => 'visitante', 'product_id' => $product->id, 'quantity' => 2]);

    Cart::mergeSessionIntoUser('visitante', $customer->id);

    expect(Cart::query()->sole())
        ->user_id->toBe($customer->id)
        ->quantity->toBe(3);
});
