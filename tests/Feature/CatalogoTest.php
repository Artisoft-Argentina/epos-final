<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    Storage::fake('public');
    $this->seedBusiness();
});

function imageOf(Product $product, int $order, bool $primary = false): ProductImage
{
    return $product->images()->create([
        'filename' => "img$order.webp", 'path' => "products/{$product->id}/img$order.webp",
        'medium_path' => "products/{$product->id}/img{$order}_md.webp", 'thumbnail_path' => "products/{$product->id}/img{$order}_thumb.webp",
        'is_primary' => $primary, 'sort_order' => $order,
    ]);
}

it('ART-06 no elimina la lista del mostrador ni la de la tienda', function (string $flag) {
    $this->signIn('admin');
    $other = PriceList::query()->create(['name' => 'Mayorista', 'percentage' => 20, 'active' => true, 'pricing_strategy' => 'list']);
    $default = PriceList::query()->where($flag, true)->first();
    $default ??= tap(PriceList::query()->first())->update([$flag => true]);

    $this->delete(route('price-lists.destroy', $default))->assertSessionHas('error');

    expect(PriceList::query()->whereKey($default->id)->exists())->toBeTrue()
        ->and(PriceList::query()->whereKey($other->id)->exists())->toBeTrue();
})->with(['mostrador' => 'default_pos', 'tienda' => 'default_ecommerce']);

it('ART-06 elimina una lista común y sus precios, y no la última activa', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    $extra = PriceList::query()->create(['name' => 'Mayorista', 'percentage' => 20, 'active' => true, 'pricing_strategy' => 'list']);
    $extra->products()->attach($product->id, ['price' => 1200, 'is_manual' => false]);

    $this->delete(route('price-lists.destroy', $extra))->assertSessionHas('success');
    expect(PriceList::query()->whereKey($extra->id)->exists())->toBeFalse();

    $last = PriceList::query()->sole();
    $this->delete(route('price-lists.destroy', $last))->assertSessionHas('error');
    expect(PriceList::query()->whereKey($last->id)->exists())->toBeTrue();
});

it('ART-06 no elimina una lista con ventas', function () {
    $admin = $this->signIn('admin');
    $this->createSale($admin, $this->createCustomer(), $this->createProduct());
    $extra = PriceList::query()->create(['name' => 'Mayorista', 'percentage' => 20, 'active' => true, 'pricing_strategy' => 'list']);
    $sale = App\Models\Sale::query()->first();
    $sale->update(['price_list_id' => $extra->id]);

    $this->delete(route('price-lists.destroy', $extra))->assertSessionHas('error');

    expect(PriceList::query()->whereKey($extra->id)->exists())->toBeTrue();
});

it('ART-06 el vendedor no elimina listas', function () {
    $this->signIn('vendedor');
    $extra = PriceList::query()->create(['name' => 'Mayorista', 'percentage' => 20, 'active' => true, 'pricing_strategy' => 'list']);

    $this->delete(route('price-lists.destroy', $extra))->assertForbidden();
});

it('ART-07 sube imágenes y la primera queda como principal', function () {
    $this->signIn('admin');
    $product = $this->createProduct();

    $this->post(route('products.images.store', $product), ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]])
        ->assertOk();

    $images = $product->images()->orderBy('sort_order')->get();
    expect($images)->toHaveCount(2)
        ->and($images[0]->is_primary)->toBeTrue()
        ->and($images[1]->is_primary)->toBeFalse();
    Storage::disk('public')->assertExists($images[0]->path);
});

it('ART-07 no acepta más de 5 imágenes ni archivos que no son imágenes', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    foreach (range(0, 3) as $i) {
        imageOf($product, $i, $i === 0);
    }

    $this->postJson(route('products.images.store', $product), ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])
        ->assertJsonValidationErrors('images');
    $this->postJson(route('products.images.store', $product), ['images' => [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')]])
        ->assertJsonValidationErrors('images.0');

    expect($product->images()->count())->toBe(4);
});

it('ART-07 cambia la principal y deja una sola', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    imageOf($product, 0, true);
    $second = imageOf($product, 1);

    $this->post(route('products.images.set-primary', $second))->assertSessionHas('success');

    expect($product->images()->where('is_primary', true)->pluck('id')->all())->toBe([$second->id]);
});

it('ART-07 reordena las imágenes y la tienda muestra primero la principal', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    $a = imageOf($product, 0);
    $b = imageOf($product, 1, true);
    $c = imageOf($product, 2);

    $this->post(route('products.images.order', $product), ['images' => [['id' => $c->id, 'order' => 0], ['id' => $a->id, 'order' => 1], ['id' => $b->id, 'order' => 2]]])->assertRedirect();

    expect($product->images()->orderBy('sort_order')->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);

    $this->signIn('cliente');
    $shown = Inertia\Testing\AssertableInertia::fromTestResponse($this->get(route('shop.show', $product)))->toArray()['props'];
    expect($shown['articulo']['images'][0]['id'])->toBe($b->id);
});

it('ART-07 no reordena imágenes de otro artículo', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    $other = $this->createProduct(1, 1000, ['sku' => 'OTRO-1', 'name' => 'Otro']);
    $foreign = imageOf($other, 7);

    $this->post(route('products.images.order', $product), ['images' => [['id' => $foreign->id, 'order' => 0]]])->assertSessionHasErrors('images.0.id');

    expect($foreign->refresh()->sort_order)->toBe(7);
});

it('ART-07 elimina la imagen con sus versiones', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    $image = imageOf($product, 0, true);
    foreach ([$image->path, $image->medium_path, $image->thumbnail_path] as $path) {
        Storage::disk('public')->put($path, 'x');
    }

    $this->delete(route('products.images.destroy', $image))->assertSessionHas('success');

    expect(ProductImage::query()->count())->toBe(0);
    foreach ([$image->path, $image->medium_path, $image->thumbnail_path] as $path) {
        Storage::disk('public')->assertMissing($path);
    }
});

it('ART-07 el vendedor no administra imágenes', function () {
    $this->signIn('vendedor');
    $product = $this->createProduct();

    $this->post(route('products.images.store', $product), ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
    $this->delete(route('products.images.destroy', imageOf($product, 0)))->assertForbidden();
});

it('ART-09 el código impreso encuentra el artículo en el lector', function (array $attributes, string $printed) {
    $this->signIn('admin');
    $product = $this->createProduct(5, 1500, $attributes);

    $this->get(route('products.barcode', $product))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get(route('products.qr', $product))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

    $this->postJson(route('scanner.buscar'), ['codigo' => $printed === 'id' ? $product->id : $printed])
        ->assertOk()->assertJsonPath('articulo.id', $product->id);
})->with([
    'con EAN' => [['ean' => '7790001000012'], '7790001000012'],
    'solo SKU' => [[], 'MAR-1'],
]);

it('ART-09 el escáner rechaza un código vacío o desconocido', function () {
    $this->signIn('vendedor');
    $this->createProduct();

    $this->postJson(route('scanner.buscar'), [])->assertStatus(400);
    $this->postJson(route('scanner.buscar'), ['codigo' => 'NO-EXISTE'])->assertNotFound();
});

it('ART-09 imprime la etiqueta de un artículo y las de varios', function () {
    $this->signIn('admin');
    $one = $this->createProduct();
    $two = $this->createProduct(1, 900, ['sku' => 'SER-1', 'name' => 'Serrucho']);

    $this->get(route('products.codes', $one))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->post(route('products.print-labels'), ['articulos' => [$one->id, $two->id]])->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('ART-09 no imprime etiquetas sin artículos o con artículos que no existen', function (array $payload) {
    $this->signIn('admin');

    $this->post(route('products.print-labels'), $payload)->assertSessionHasErrors('articulos');
})->with(['sin artículos' => [[]], 'lista vacía' => [['articulos' => []]]]);

it('ART-10 crea, edita y desactiva categorías y marcas', function (string $kind, string $model) {
    $this->signIn('admin');

    $this->post(route("$kind.store"), ['name' => 'Nueva'])->assertSessionHas('success');
    $item = $model::query()->where('name', 'Nueva')->sole();
    expect($item->active)->toBeTrue();

    $this->put(route("$kind.update", $item), ['name' => 'Renombrada'])->assertSessionHas('success');
    $this->patch(route("$kind.toggle-active", $item))->assertSessionHas('success');

    expect($item->refresh()->name)->toBe('Renombrada')->and($item->active)->toBeFalse();

    $this->patch(route("$kind.toggle-active", $item));
    expect($item->refresh()->active)->toBeTrue();
})->with(['categorías' => ['categories', Category::class], 'marcas' => ['brands', Brand::class]]);

it('ART-10 exige un nombre', function (string $kind) {
    $this->signIn('admin');

    $this->post(route("$kind.store"), ['name' => ''])->assertSessionHasErrors('name');
})->with(['categories', 'brands']);

it('ART-10 no elimina una categoría o marca con artículos y sí una sin artículos', function (string $kind, string $model, string $column) {
    $this->signIn('admin');
    $used = $model::query()->create(['name' => 'Usada']);
    $free = $model::query()->create(['name' => 'Libre']);
    $this->createProduct(1, 1500, [$column => $used->id]);

    $this->delete(route("$kind.destroy", $used))->assertSessionHas('error');
    $this->delete(route("$kind.destroy", $free))->assertSessionHas('success');

    expect($model::query()->whereKey($used->id)->exists())->toBeTrue()
        ->and($model::query()->whereKey($free->id)->exists())->toBeFalse();
})->with([
    'categorías' => ['categories', Category::class, 'category_id'],
    'marcas' => ['brands', Brand::class, 'brand_id'],
]);

it('ART-10 el vendedor no administra categorías ni marcas', function () {
    $this->signIn('vendedor');

    $this->post(route('categories.store'), ['name' => 'X'])->assertForbidden();
    $this->post(route('brands.store'), ['name' => 'X'])->assertForbidden();
});
