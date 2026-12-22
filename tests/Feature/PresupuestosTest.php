<?php

use App\Models\Customer;
use App\Models\PointOfSale;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
});

/** Un presupuesto de $1.500 hecho por el usuario indicado. */
function quoteOf(User $user, int $number): Quote
{
    $customer = Customer::query()->first() ?? test()->createCustomer();
    $product = Product::query()->first() ?? test()->createProduct();

    $quote = Quote::query()->create([
        'pos_number' => 1, 'voucher_letter' => 'P', 'quote_number' => $number, 'tax_id' => '', 'date' => now(), 'discount' => 0,
        'surcharge' => 0, 'subtotal' => 1500, 'total' => 1500, 'customer_id' => $customer->id, 'user_id' => $user->id,
    ]);
    $quote->products()->attach($product->id, [
        'sku' => 'MAR-1', 'name' => 'Martillo', 'unit' => 'Unidad', 'quantity' => 1,
        'discount' => 0, 'tax_rate' => 21, 'unit_price' => 1500, 'subtotal' => 1500,
    ]);

    return $quote;
}

function anotherSeller(): User
{
    return User::factory()->create(['point_of_sale_id' => test()->seller->point_of_sale_id])->assignRole('vendedor');
}

it('PRE-1.4 muestra al vendedor solo sus presupuestos', function () {
    $own = quoteOf($this->seller, 1);
    quoteOf(anotherSeller(), 2);

    $this->get(route('quotes.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('presupuestos.data', 1)
        ->where('presupuestos.data.0.id', $own->id));

    $this->signIn('admin');
    $this->get(route('quotes.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('presupuestos.data', 2));
});

it('PRE-1.5 no deja operar el presupuesto de otro vendedor', function (string $method, string $route, int $adminStatus) {
    $quote = quoteOf(anotherSeller(), 1);
    $request = fn () => $this->call($method, route($route, $quote));

    $request()->assertForbidden();
    expect(Quote::query()->count())->toBe(1)
        ->and(Sale::query()->count())->toBe(0);

    $this->signIn('admin');
    expect($request()->status())->toBe($adminStatus)
        ->and(Quote::query()->count())->toBe($route === 'quotes.destroy' ? 0 : 1)
        ->and(Sale::query()->count())->toBe($route === 'quotes.convert-to-sale' ? 1 : 0);
})->with([
    'abrir' => ['GET', 'quotes.show', 200],
    'eliminar' => ['DELETE', 'quotes.destroy', 302],
    'convertir en venta' => ['POST', 'quotes.convert-to-sale', 302],
]);

it('deja al vendedor operar sus propios presupuestos', function () {
    $quote = quoteOf($this->seller, 1);

    $this->get(route('quotes.show', $quote))->assertOk();
    $this->post(route('quotes.convert-to-sale', $quote))->assertRedirect();

    expect(Sale::query()->sole()->user_id)->toBe($this->seller->id);

    $this->delete(route('quotes.destroy', $quote))->assertRedirect(route('quotes.index'));
    expect(Quote::query()->count())->toBe(0);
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

it('PRE-1.6 convierte el presupuesto una sola vez', function () {
    $quote = quoteOf($this->seller, 1);

    $this->post(route('quotes.convert-to-sale', $quote))->assertSessionHas('success');
    $this->post(route('quotes.convert-to-sale', $quote))->assertSessionHas('error');

    $sale = Sale::query()->sole();
    expect($quote->fresh()->sale_id)->toBe($sale->id)
        ->and((float) $sale->customer->fresh()->sales()->notCancelled()->sum('total'))->toBe(1500.0);

    $this->get(route('quotes.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('presupuestos.data.0.sale_id', $sale->id));
});

it('PRE-1.7 numera la venta convertida con el contador del punto de venta y deja las entregas pendientes', function () {
    $customer = $this->createCustomer();
    $product = $this->createProduct();
    $first = $this->createSale($this->seller, $customer, $product);
    $quote = quoteOf($this->seller, 1);

    $this->post(route('quotes.convert-to-sale', $quote))->assertSessionHas('success');

    $sale = Sale::query()->whereKeyNot($first->id)->sole();
    expect($sale->invoice_number)->toBe($first->invoice_number + 1)
        ->and($sale->point_of_sale_id)->toBe($this->seller->point_of_sale_id)
        ->and($sale->warehouse_id)->not->toBeNull()
        ->and($sale->deliveries()->pending()->count())->toBe(1)
        ->and($sale->deliveries()->pending()->sole()->quantity)->toBe(1);
});

it('PRE-1.8 rechaza convertir un presupuesto con un precio menor al costo', function () {
    $quote = quoteOf($this->seller, 1);
    $quote->products()->updateExistingPivot(Product::query()->value('id'), ['unit_price' => 500, 'subtotal' => 500]);

    $this->post(route('quotes.convert-to-sale', $quote))->assertSessionHas('error');

    expect(Sale::query()->count())->toBe(0)
        ->and($quote->fresh()->sale_id)->toBeNull();
});

it('PRE-1.3 el detalle muestra el cliente, las líneas y el total', function () {
    config(['inertia.ssr.enabled' => false]);
    $quote = quoteOf($this->seller, 1);

    $props = AssertableInertia::fromTestResponse($this->get(route('quotes.show', $quote))->assertOk())->toArray()['props'];

    expect($props['presupuesto']['customer']['business_name'])->toBe(Customer::query()->first()->business_name)
        ->and($props['presupuesto']['products'])->toHaveCount(1)
        ->and($props['presupuesto']['products'][0]['pivot']['name'])->toBe('Martillo')
        ->and((float) $props['presupuesto']['total'])->toBe(1500.0);
});

it('PRE-1.3 eliminar un presupuesto lo saca de la lista sin tocar el stock ni crear ventas', function () {
    config(['inertia.ssr.enabled' => false]);
    $quote = quoteOf($this->seller, 1);
    $stock = $this->stockOf(Product::query()->first());

    $this->delete(route('quotes.destroy', $quote))->assertRedirect(route('quotes.index'))->assertSessionHas('success');

    $listed = AssertableInertia::fromTestResponse($this->get(route('quotes.index')))->toArray()['props']['presupuestos']['data'];
    expect($listed)->toBeEmpty()
        ->and($this->stockOf(Product::query()->first()))->toBe($stock)
        ->and(Sale::query()->count())->toBe(0);
});

it('PRE-1.3 eliminar un presupuesto ya convertido no toca la venta', function () {
    $quote = quoteOf($this->seller, 1);
    $this->post(route('quotes.convert-to-sale', $quote))->assertRedirect();

    $this->delete(route('quotes.destroy', $quote))->assertRedirect(route('quotes.index'));

    expect(Quote::query()->count())->toBe(0)->and(Sale::query()->count())->toBe(1);
});

it('PRE-1.10 el formulario de edición trae el presupuesto con sus líneas', function () {
    $quote = quoteOf($this->seller, 1);

    $this->get(route('quotes.edit', $quote))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Quotes/Edit')
            ->where('presupuesto.id', $quote->id)
            ->has('presupuesto.products', 1)
            ->has('clientes')
            ->has('articulos'));
});

it('PRE-1.10 editar cambia cliente, líneas y total, y conserva el número', function () {
    $quote = quoteOf($this->seller, 7);
    $other = $this->createCustomer(['business_name' => 'Otro Cliente SA', 'dni' => '30999888']);
    $product = $this->createProduct();

    $this->put(route('quotes.update', $quote), [
        'customer_id' => $other->id,
        'articulos' => [['articulo_id' => $product->id, 'cantidad' => 3, 'precio' => 200]],
    ])->assertRedirect(route('quotes.index'));

    $quote->refresh();
    expect($quote->quote_number)->toBe(7)
        ->and($quote->customer_id)->toBe($other->id)
        ->and((float) $quote->total)->toBe(600.0)
        ->and((float) $quote->subtotal)->toBe(600.0)
        ->and($quote->products)->toHaveCount(1)
        ->and($quote->products->first()->pivot->quantity)->toBe(3)
        ->and((float) $quote->products->first()->pivot->unit_price)->toBe(200.0)
        ->and(Quote::query()->count())->toBe(1)
        ->and(Sale::query()->count())->toBe(0)
        ->and($this->stockOf($product))->toBe(10);
});

it('PRE-1.10 no edita un presupuesto sin líneas ni con un cliente inexistente', function (array $payload) {
    $quote = quoteOf($this->seller, 1);

    $this->put(route('quotes.update', $quote), $payload)->assertSessionHasErrors();

    expect((float) $quote->fresh()->total)->toBe(1500.0)
        ->and($quote->fresh()->products)->toHaveCount(1);
})->with([
    'sin líneas' => [['customer_id' => '00000000-0000-0000-0000-000000000000', 'articulos' => []]],
    'sin cliente' => [['articulos' => [['articulo_id' => '00000000-0000-0000-0000-000000000000', 'cantidad' => 1, 'precio' => 1]]]],
]);

it('PRE-1.10 no edita un presupuesto ya convertido en venta', function (string $method, string $route) {
    $quote = quoteOf($this->seller, 1);
    $this->post(route('quotes.convert-to-sale', $quote))->assertRedirect();
    $product = Product::query()->first();

    $this->call($method, route($route, $quote), [
        'customer_id' => $quote->customer_id,
        'articulos' => [['articulo_id' => $product->id, 'cantidad' => 9, 'precio' => 1]],
    ])->assertForbidden();

    expect((float) $quote->fresh()->total)->toBe(1500.0)
        ->and(Sale::query()->count())->toBe(1);
})->with([
    'abrir el formulario' => ['GET', 'quotes.edit'],
    'guardar' => ['PUT', 'quotes.update'],
]);

it('PRE-1.10 el vendedor no edita el presupuesto de otro y el administrador sí', function () {
    $quote = quoteOf(anotherSeller(), 1);
    $product = Product::query()->first();
    $payload = [
        'customer_id' => $quote->customer_id,
        'articulos' => [['articulo_id' => $product->id, 'cantidad' => 2, 'precio' => 100]],
    ];

    $this->get(route('quotes.edit', $quote))->assertForbidden();
    $this->put(route('quotes.update', $quote), $payload)->assertForbidden();
    expect((float) $quote->fresh()->total)->toBe(1500.0);

    $this->signIn('admin');
    $this->get(route('quotes.edit', $quote))->assertOk();
    $this->put(route('quotes.update', $quote), $payload)->assertRedirect(route('quotes.index'));
    expect((float) $quote->fresh()->total)->toBe(200.0);
});
/** Crea un presupuesto desde el formulario y devuelve el último guardado. */
function createQuoteFromForm(): Quote
{
    test()->post(route('quotes.store'), [
        'customer_id' => Customer::query()->value('id'),
        'articulos' => [['articulo_id' => Product::query()->value('id'), 'cantidad' => 1, 'precio' => 1500]],
    ])->assertRedirect(route('quotes.index'));

    return Quote::query()->latest('quote_number')->first();
}

it('PRE-1.9 numera los presupuestos de a uno sin repetir', function () {
    $this->createCustomer();
    $this->createProduct();

    $numbers = collect(range(1, 3))->map(fn () => createQuoteFromForm()->quote_number);

    expect($numbers->all())->toBe([1, 2, 3]);
});

it('PRE-1.9 no reutiliza el número de un presupuesto eliminado', function () {
    $this->createCustomer();
    $this->createProduct();
    createQuoteFromForm();
    $last = createQuoteFromForm();

    $this->delete(route('quotes.destroy', $last))->assertRedirect();

    expect(createQuoteFromForm()->quote_number)->toBe(3);
});

it('PRE-1.9 lleva el punto de venta del vendedor', function () {
    $this->createCustomer();
    $this->createProduct();
    $branch = PointOfSale::getDefault()->replicate()->fill(['name' => 'Sucursal', 'pos_number' => 99, 'is_default' => false]);
    $branch->save();
    $this->seller->update(['point_of_sale_id' => $branch->id]);

    expect(createQuoteFromForm()->pos_number)->toBe(99);

    $this->seller->update(['point_of_sale_id' => null]);
    $this->seller->unsetRelation('pointOfSale');

    expect(createQuoteFromForm()->pos_number)->toBe(PointOfSale::getDefault()->pos_number);
});
