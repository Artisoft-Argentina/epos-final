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

it('TIE-10 la tienda no muestra ni deja comprar un artículo desactivado', function () {
    $product = $this->createProduct(attributes: ['sku' => 'OFF-1', 'name' => 'Desactivado', 'active' => false]);

    $this->get(route('shop.show', $product))->assertNotFound();
    $this->post(route('cart.add', $product), ['quantity' => 1])->assertNotFound();
    $this->get(route('shop.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('articulos.data', 0));

    expect(Cart::query()->count())->toBe(0);
});

function cartItemOf(int $quantity = 2): Cart
{
    $product = test()->createProduct(price: 1500, attributes: ['sku' => 'CAR-'.Cart::query()->count()]);
    test()->post(route('cart.add', $product), ['quantity' => $quantity]);

    return Cart::query()->where('product_id', $product->id)->firstOrFail();
}

it('TIE-06 cambia la cantidad de un artículo del carrito', function () {
    $this->signIn('cliente');
    $item = cartItemOf();

    $this->patch(route('cart.update', $item), ['quantity' => 5])->assertSessionHas('success');

    expect($item->fresh()->quantity)->toBe(5);
});

it('TIE-06 no acepta una cantidad menor a 1 ni decimal', function (mixed $quantity) {
    $this->signIn('cliente');
    $item = cartItemOf();

    $this->patch(route('cart.update', $item), ['quantity' => $quantity])->assertSessionHasErrors('quantity');

    expect($item->fresh()->quantity)->toBe(2);
})->with(['cero' => 0, 'negativa' => -1, 'decimal' => 1.5, 'texto' => 'abc']);

it('TIE-06 quita un artículo del carrito y deja los demás', function () {
    $this->signIn('cliente');
    $first = cartItemOf();
    $second = cartItemOf(1);

    $this->delete(route('cart.remove', $first))->assertSessionHas('success');

    expect(Cart::query()->count())->toBe(1)->and(Cart::query()->first()->id)->toBe($second->id);
});

it('TIE-06 vacía el carrito propio y no toca el de otro', function () {
    $other = $this->signIn('cliente');
    $theirs = cartItemOf();
    $me = $this->signIn('cliente');
    cartItemOf();

    $this->delete(route('cart.clear'))->assertRedirect(route('cart.index'));

    expect(Cart::query()->where('user_id', $me->id)->count())->toBe(0)->and(Cart::query()->whereKey($theirs->id)->count())->toBe(1);
});

it('TIE-11 el carrito marca los artículos que ya no están a la venta', function (array $change, bool $available) {
    config(['inertia.ssr.enabled' => false]);
    $this->signIn('cliente');
    $kept = cartItemOf();
    $changed = cartItemOf();
    $changed->product->update($change);

    $this->get(route('cart.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('cartItems', 2)
        ->where('cartItems.0.available', true)
        ->where('cartItems.1.available', $available));
})->with([
    'desactivado' => [['active' => false], false],
    'despublicado' => [['published' => false], false],
    'sigue a la venta' => [['name' => 'Otro nombre'], true],
]);
