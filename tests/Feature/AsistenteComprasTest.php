<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AI\GroqService;
use App\Services\PdfProcessorService;
use Database\Seeders\InitSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Como en una instalación nueva: sin clave de IA la pantalla tiene que funcionar igual.
    config(['telegram-agents.groq.api_key' => null]);

    $this->seed([RoleSeeder::class, InitSeeder::class]);
    $this->actingAs(User::factory()->create()->assignRole('admin'));

    $this->product = Product::create([
        'sku' => 'ART-1', 'name' => 'Martillo', 'unit' => 'UN', 'cost' => 100, 'tax_rate' => 21,
        'min_stock' => 0, 'category_id' => Category::create(['name' => 'General'])->id, 'active' => true,
    ]);
});

it('COM-05 suma el stock una sola vez y deja el movimiento registrado', function () {
    $warehouse = Warehouse::getDefault();
    Stock::create(['product_id' => $this->product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 3, 'active' => true]);

    $this->postJson('/asistente-compras/add-inventory', [
        'items' => [['articulo_id' => $this->product->id, 'cantidad' => 5]],
    ])->assertOk()->assertJson([
        'success' => true,
        'added' => [['articulo' => 'Martillo', 'cantidad' => 5]],
        'errors' => [],
    ]);

    expect(Stock::sole()->quantity)->toBe(8);
    expect(StockMovement::sole())
        ->type->toBe(StockMovement::TYPE_ASSISTANT_ENTRY)
        ->quantity->toBe(5);
});

it('COM-05 rechaza artículos inexistentes y cantidades inválidas', function () {
    $this->postJson('/asistente-compras/add-inventory', [
        'items' => [
            ['articulo_id' => fake()->uuid(), 'cantidad' => 1],
            ['articulo_id' => $this->product->id, 'cantidad' => 0],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.articulo_id', 'items.1.cantidad']);

    expect(StockMovement::count())->toBe(0);
});

it('COM-05 dice qué artículo tiene mal la cantidad', function (float $quantity) {
    $this->postJson('/asistente-compras/add-inventory', [
        'items' => [
            ['articulo_id' => $this->product->id, 'descripcion' => 'Martillo', 'cantidad' => 2],
            ['articulo_id' => $this->product->id, 'descripcion' => 'Cable', 'cantidad' => $quantity],
        ],
    ])->assertUnprocessable()->assertJsonPath('errors', [
        'items.1.cantidad' => ['La cantidad de «Cable» tiene que ser un número entero mayor a 0.'],
    ]);

    expect(StockMovement::count())->toBe(0);
})->with(['decimal' => 2.5, 'cero' => 0, 'negativa' => -1]);

it('COM-05 no asigna a un ítem sin código el artículo del ítem anterior', function () {
    $enrich = new ReflectionMethod(PdfProcessorService::class, 'enrichItems');

    $items = $enrich->invoke(app(PdfProcessorService::class), [
        ['codigo' => 'ART-1', 'descripcion' => 'Martillo', 'cantidad' => 1],
        ['codigo' => '', 'descripcion' => 'Otra cosa', 'cantidad' => 1],
    ]);

    expect($items[0]['articulo_id'])->toBe($this->product->id);
    expect($items[1]['encontrado'])->toBeFalse();
});

it('COM-05 avisa que falta la clave de IA sin llamar al servicio', function () {
    Http::fake();

    expect(fn () => app(GroqService::class)->chat([]))->toThrow(Exception::class, 'GROQ_API_KEY');

    Http::assertNothingSent();
});
