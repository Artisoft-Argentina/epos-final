<?php

use App\Models\Category;
use App\Models\PriceList;
use App\Models\Product;

beforeEach(fn () => $this->signIn('admin'));

it('ART-01 da de alta un artículo y calcula su precio', function () {
    Category::query()->create(['name' => 'Herramientas']);

    $page = visit('/products/create')
        ->fill('name', 'Destornillador')
        ->fill('cost', '1000');

    $this->pick($page, 'Seleccionar...', 'Herramientas')
        ->click('[type="submit"]')
        ->assertPathIs('/products')
        ->assertSee('Destornillador');

    $price = Product::query()->sole()->priceLists()->sole()->pivot->price;
    expect((float) $price)->toBe(1500.0);
});

it('ART-02 crea una lista de precios y calcula los precios de los artículos', function () {
    $product = $this->createProduct();

    visit('/price-lists')
        ->click('Nueva Lista')
        ->fill('name', 'Mayorista')
        ->fill('percentage', '20')
        ->click('[role="dialog"] [type="submit"]')
        ->assertSee('Mayorista');

    $list = PriceList::query()->where('name', 'Mayorista')->sole();
    expect((float) $list->products()->find($product->id)?->pivot->price)->toBe(1200.0);
});
