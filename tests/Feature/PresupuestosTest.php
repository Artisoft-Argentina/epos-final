<?php

use App\Models\PriceList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
});

it('el formulario de presupuesto recibe el precio de la lista del mostrador', function () {
    $product = $this->createProduct(price: 1500);
    $other = PriceList::query()->create(['name' => 'Mayorista', 'default_pos' => false]);
    $other->products()->attach($product->id, ['price' => 900, 'is_manual' => false]);

    $this->get(route('quotes.create'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Quotes/Create')
            ->where('articulos.0.price', 1500));
});

it('guarda el presupuesto con el cliente elegido', function () {
    $customer = $this->createCustomer();
    $product = $this->createProduct();

    $this->post(route('quotes.store'), [
        'customer_id' => $customer->id,
        'articulos' => [['articulo_id' => $product->id, 'cantidad' => 2, 'precio' => 1500]],
    ])->assertRedirect(route('quotes.index'));

    $this->assertDatabaseHas('quotes', ['customer_id' => $customer->id, 'total' => 3000]);
    expect($this->stockOf($product))->toBe(10);
});
