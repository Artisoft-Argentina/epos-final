<?php

use App\Models\PriceHistory;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
    $this->list = PriceList::query()->first();
    $this->product = $this->createProduct(10, 1500);
    $this->customer = $this->createCustomer();
});

function priceOf(Product $product, PriceList $list): array
{
    $pivot = $list->products()->whereKey($product->id)->first()->pivot;

    return [(float) $pivot->price, (bool) $pivot->is_manual];
}

/** @return array<string, mixed> */
function listData(PriceList $list, array $overrides = []): array
{
    return [
        'name' => $list->name, 'percentage' => $list->percentage, 'pricing_strategy' => 'list',
        'default_pos' => true, 'default_ecommerce' => true, ...$overrides,
    ];
}

it('ART-04 fija un precio a mano, lo marca como manual y deja el historial', function () {
    $admin = $this->signIn('admin');

    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => 1800])
        ->assertSessionHas('success');

    expect(priceOf($this->product, $this->list))->toBe([1800.0, true]);
    $history = PriceHistory::query()->where('type', 'price_override')->sole();
    expect((float) $history->old_value)->toBe(1500.0)->and((float) $history->new_value)->toBe(1800.0)->and($history->user_id)->toBe($admin->id);
});

it('ART-04 la venta usa el precio fijado a mano como precio de lista', function () {
    $this->signIn('admin');
    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => 1800]);

    $sale = $this->createSale($this->signIn('vendedor'), $this->customer, $this->product, 1, [
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 1800]],
    ]);

    expect((float) $sale->total)->toBe(1800.0);
});

it('ART-04 no acepta un precio en cero, negativo o vacío', function (mixed $price) {
    $this->signIn('admin');

    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => $price])
        ->assertSessionHasErrors('price');
    expect(priceOf($this->product, $this->list))->toBe([1500.0, false]);
})->with(['cero' => 0, 'negativo' => -5, 'vacío' => '', 'texto' => 'caro']);

it('ART-04 el vendedor no puede fijar precios', function () {
    $this->signIn('vendedor');

    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => 1800])->assertForbidden();
    expect(priceOf($this->product, $this->list))->toBe([1500.0, false]);
});

it('ART-05 al cambiar el porcentaje de la lista recalcula solo los precios automáticos', function () {
    $this->signIn('admin');
    $manual = $this->createProduct(0, 1500, ['sku' => 'MAN-1', 'name' => 'Manual']);
    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $manual->id, 'price' => 1234]);

    $this->put(route('price-lists.update', $this->list), listData($this->list, ['percentage' => 100]))->assertRedirect(route('price-lists.index'));

    expect(priceOf($this->product, $this->list))->toBe([2000.0, false])
        ->and(priceOf($manual, $this->list))->toBe([1234.0, true]);
});

it('ART-05 recalcular solo automáticos respeta los manuales y recalcular todo los pisa', function () {
    $this->signIn('admin');
    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => 1234]);
    $this->list->update(['percentage' => 80]);

    $this->post(route('price-lists.recalculate', $this->list), ['strategy' => 'auto_only'])->assertSessionHas('success');
    expect(priceOf($this->product, $this->list))->toBe([1234.0, true]);

    $this->post(route('price-lists.recalculate', $this->list), ['strategy' => 'all'])->assertSessionHas('success');
    expect(priceOf($this->product, $this->list))->toBe([1800.0, false]);
});

it('ART-05 rechaza una estrategia inválida y al vendedor', function () {
    $this->signIn('admin');
    $this->post(route('price-lists.recalculate', $this->list), ['strategy' => 'borrar'])->assertSessionHasErrors('strategy');

    $this->signIn('vendedor');
    $this->post(route('price-lists.recalculate', $this->list), ['strategy' => 'all'])->assertForbidden();
});

it('ART-05 cambiar solo el nombre de la lista no toca los precios', function () {
    $this->signIn('admin');
    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => 1234]);

    $this->put(route('price-lists.update', $this->list), listData($this->list, ['name' => 'Mostrador 2']))->assertRedirect();

    expect($this->list->fresh()->name)->toBe('Mostrador 2')->and(priceOf($this->product, $this->list))->toBe([1234.0, true]);
});

it('ART-08 un artículo desactivado no se puede vender', function () {
    $this->signIn('admin');
    $this->patch(route('products.toggle-active', $this->product))->assertSessionHas('success');
    expect($this->product->fresh()->active)->toBeFalse();

    $this->signIn('vendedor');
    $this->post(route('sales.store'), [
        'customer_id' => $this->customer->id, 'price_list_id' => $this->list->id, 'payment_method' => 'efectivo',
        'payment_amount' => 0, 'auto_delivery' => true,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 1500]],
    ]);

    expect(Sale::query()->count())->toBe(0)->and($this->stockOf($this->product))->toBe(10);
});

it('ART-08 al volver a activar un artículo tiene el precio actual de la lista', function () {
    $this->signIn('admin');
    $this->patch(route('products.toggle-active', $this->product));
    $this->put(route('price-lists.update', $this->list), listData($this->list, ['percentage' => 100]));

    $this->patch(route('products.toggle-active', $this->product));

    expect(priceOf($this->product, $this->list))->toBe([2000.0, false]);
});

/** Crea una lista mientras el artículo está desactivado y devuelve la lista nueva. */
function listCreatedWhileInactive(Product $product): PriceList
{
    test()->signIn('admin');
    test()->patch(route('products.toggle-active', $product));
    test()->post(route('price-lists.store'), [
        'name' => 'Gremio', 'percentage' => 100, 'pricing_strategy' => 'list', 'default_pos' => false, 'default_ecommerce' => false,
    ])->assertRedirect();

    return PriceList::query()->where('name', 'Gremio')->firstOrFail();
}

it('ART-12 un artículo desactivado no recibe precio en la lista nueva y lo recibe al activarlo', function () {
    $gremio = listCreatedWhileInactive($this->product);
    expect($gremio->products()->whereKey($this->product->id)->exists())->toBeFalse();

    $this->patch(route('products.toggle-active', $this->product));

    expect(priceOf($this->product, $gremio))->toBe([2000.0, false]);
});

it('ART-12 al activarlo desde la edición también recibe el precio de la lista nueva', function () {
    $gremio = listCreatedWhileInactive($this->product);
    $product = $this->product->fresh();

    $this->put(route('products.update', $product), [
        'name' => $product->name, 'unit' => $product->unit, 'cost' => $product->cost, 'tax_rate' => $product->tax_rate,
        'min_stock' => 0, 'category_id' => $product->category_id, 'active' => true, 'published' => true,
    ])->assertRedirect();

    expect($product->fresh()->active)->toBeTrue()
        ->and(priceOf($product, $gremio))->toBe([2000.0, false]);
});

it('ART-12 al activarlo conserva el precio manual que ya tenía en otra lista', function () {
    $gremio = listCreatedWhileInactive($this->product);
    $this->post(route('price-lists.override-price', $this->list), ['product_id' => $this->product->id, 'price' => 1800]);

    $this->patch(route('products.toggle-active', $this->product));

    expect(priceOf($this->product, $this->list))->toBe([1800.0, true])
        ->and(priceOf($this->product, $gremio))->toBe([2000.0, false]);
});

it('ART-08 las ventas anteriores conservan sus líneas cuando se elimina el artículo', function () {
    $sale = $this->createSale($this->signIn('vendedor'), $this->customer, $this->product, 2, ['auto_delivery' => false]);
    $this->signIn('admin');

    $this->delete(route('products.destroy', $this->product))->assertRedirect(route('products.index'));
    expect(Product::query()->find($this->product->id))->toBeNull();

    $sale = $sale->fresh();
    expect($sale->products)->toHaveCount(1)
        ->and($sale->products->first()->pivot->name)->toBe('Martillo')
        ->and((float) $sale->total)->toBe(3000.0);
    $this->get(route('sales.show', $sale))->assertOk();
});

it('ART-08 el vendedor no desactiva ni elimina artículos', function () {
    $this->signIn('vendedor');

    $this->patch(route('products.toggle-active', $this->product))->assertForbidden();
    $this->delete(route('products.destroy', $this->product))->assertForbidden();
    expect($this->product->fresh()->active)->toBeTrue();
});

/** Un artículo con stock repartido en dos almacenes, para probar que se suman. */
function productInTwoWarehouses(object $test, string $sku, int $minStock, int $inDefault, int $inOther): Product
{
    $product = $test->createProduct($inDefault, 1000, ['sku' => $sku, 'name' => $sku, 'min_stock' => $minStock]);
    $other = Warehouse::query()->firstOrCreate(['code' => 'SEC'], ['name' => 'Depósito secundario', 'active' => true]);
    if ($inOther > 0) {
        app(StockMovementService::class)->record(Stock::forProductInWarehouse($product->id, $other->id), StockMovement::TYPE_PURCHASE_ENTRY, $inOther);
    }

    return $product;
}

/** @return array<string, mixed> */
function productListProps($test, array $query = []): array
{
    $response = $test->get(route('products.index', $query))->assertOk();

    return AssertableInertia::fromTestResponse($response)->toArray()['props'];
}

it('ART-11 suma el stock de todos los almacenes en la lista y en los indicadores', function () {
    $this->signIn('admin');
    $this->product->update(['sku' => 'BASE', 'name' => 'Base']);
    $enough = productInTwoWarehouses($this, 'SUMA', 5, 3, 4);
    $elsewhere = productInTwoWarehouses($this, 'OTRO', 5, 0, 8);
    $low = productInTwoWarehouses($this, 'BAJO', 5, 2, 1);
    $none = productInTwoWarehouses($this, 'NADA', 5, 0, 0);

    $props = productListProps($this);
    $totals = collect($props['products']['data'])->pluck('stock_total', 'sku');

    expect($totals['SUMA'])->toEqual(7)->and($totals['OTRO'])->toEqual(8)->and($totals['BAJO'])->toEqual(3)->and($totals['NADA'])->toEqual(0)
        ->and($props['kpis']['low_stock'])->toBe(1)
        ->and($props['kpis']['no_stock'])->toBe(1);

    $skus = fn (string $status) => collect(productListProps($this, ['stock_status' => $status])['products']['data'])->pluck('sku')->all();
    expect($skus('low'))->toBe(['BAJO'])->and($skus('none'))->toBe(['NADA']);
});

it('ART-11 muestra en el detalle el stock total del artículo', function () {
    $this->signIn('admin');
    $product = productInTwoWarehouses($this, 'DET', 5, 3, 4);

    $response = $this->get(route('products.show', $product))->assertOk();

    expect(AssertableInertia::fromTestResponse($response)->toArray()['props']['product']['stock_total'])->toEqual(7);
});
