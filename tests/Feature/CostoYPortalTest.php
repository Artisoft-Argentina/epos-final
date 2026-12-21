<?php

use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
});

/** El formulario de edición del artículo, con el costo indicado. */
function productForm(Product $product, float $cost): array
{
    return [
        'name' => $product->name, 'unit' => $product->unit, 'cost' => $cost, 'tax_rate' => 21, 'min_stock' => 0,
        'category_id' => $product->category_id, 'active' => true, 'published' => true,
    ];
}

it('ART-03 recalcula los precios automáticos y respeta los manuales al cambiar el costo', function () {
    $this->signIn('admin');
    $product = $this->createProduct(price: 1500);
    $auto = PriceList::query()->first();
    $auto->update(['percentage' => 50]);
    $manual = PriceList::query()->create(['name' => 'Mayorista', 'percentage' => 20, 'pricing_strategy' => 'list', 'active' => true]);
    $manual->products()->attach($product->id, ['price' => 1234, 'is_manual' => true]);

    $this->put(route('products.update', $product), productForm($product, 2000))
        ->assertRedirect(route('products.show', $product));

    $priceIn = fn (PriceList $list) => (float) $list->products()->whereKey($product->id)->first()->pivot->price;
    expect((float) $product->fresh()->cost)->toBe(2000.0)
        ->and($priceIn($auto))->toBe(3000.0)
        ->and($priceIn($manual))->toBe(1234.0);
});

it('ART-03 no toca los precios si el costo no cambia', function () {
    $this->signIn('admin');
    $product = $this->createProduct(price: 1777);

    $this->put(route('products.update', $product), productForm($product, 1000))->assertRedirect();

    expect((float) PriceList::query()->first()->products()->whereKey($product->id)->first()->pivot->price)->toBe(1777.0);
});

/** Un cliente con su usuario del portal y una venta de $1.500 a su nombre. */
function portalCustomer(string $email, string $name): array
{
    $user = User::factory()->create(['email' => $email])->assignRole('cliente');
    $customer = test()->createCustomer(['business_name' => $name, 'email' => $email, 'user_id' => $user->id, 'dni' => (string) random_int(10000000, 99999999)]);
    $sale = test()->createSale(test()->seller, $customer, Product::query()->first(), 1, ['auto_delivery' => false]);

    return [$user, $sale];
}

it('CLI-07 muestra al cliente solo sus compras, con su estado real', function () {
    $this->seller = $this->signIn('vendedor');
    $this->createProduct();
    [$ana, $anaSale] = portalCustomer('ana@example.com', 'Ana');
    [, $beaSale] = portalCustomer('bea@example.com', 'Bea');
    $anaCancelled = $this->createSale($this->seller, $anaSale->customer, Product::query()->first(), 1, ['auto_delivery' => false]);
    app(\App\Services\SaleService::class)->cancel($anaCancelled);

    $ids = fn (AssertableInertia $page, string $key) => collect($page->toArray()['props'][$key])->pluck('id')->all();

    $this->actingAs($ana)->get(route('client.dashboard'))->assertInertia(function (AssertableInertia $page) use ($anaSale, $beaSale, $anaCancelled) {
        $shown = collect($page->toArray()['props']['compras']['data']);
        expect($shown->pluck('id')->all())->toContain($anaSale->id, $anaCancelled->id)->not->toContain($beaSale->id)
            ->and($shown->firstWhere('id', $anaCancelled->id)['payment_status'])->toBe('cancelled');
    });

    $this->actingAs($ana)->get(route('user.purchases'))->assertInertia(function (AssertableInertia $page) use ($anaSale, $beaSale) {
        $shown = collect($page->toArray()['props']['sales']);
        expect($shown->pluck('id')->all())->toContain($anaSale->id)->not->toContain($beaSale->id);
    });
});

it('CLI-07 no muestra compras al usuario que no tiene cliente', function () {
    $this->seller = $this->signIn('vendedor');
    $this->createProduct();
    portalCustomer('ana@example.com', 'Ana');
    $stranger = User::factory()->create(['email' => 'nadie@example.com'])->assignRole('cliente');

    $this->actingAs($stranger)->get(route('client.dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('compras', [])->where('cliente', null));
    $this->actingAs($stranger)->get(route('user.purchases'))->assertInertia(fn (AssertableInertia $page) => $page->where('sales', []));
});
