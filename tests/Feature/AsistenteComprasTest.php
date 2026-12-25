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
        'items' => [['product_id' => $this->product->id, 'quantity' => 5]],
    ])->assertOk()->assertJson([
        'success' => true,
        'added' => [['product' => 'Martillo', 'quantity' => 5]],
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
            ['product_id' => fake()->uuid(), 'quantity' => 1],
            ['product_id' => $this->product->id, 'quantity' => 0],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.product_id', 'items.1.quantity']);

    expect(StockMovement::count())->toBe(0);
});

it('COM-05 dice qué artículo tiene mal la cantidad', function (float $quantity) {
    $this->postJson('/asistente-compras/add-inventory', [
        'items' => [
            ['product_id' => $this->product->id, 'description' => 'Martillo', 'quantity' => 2],
            ['product_id' => $this->product->id, 'description' => 'Cable', 'quantity' => $quantity],
        ],
    ])->assertUnprocessable()->assertJsonPath('errors', [
        'items.1.quantity' => ['La cantidad de «Cable» tiene que ser un número entero mayor a 0.'],
    ]);

    expect(StockMovement::count())->toBe(0);
})->with(['decimal' => 2.5, 'cero' => 0, 'negativa' => -1]);

it('COM-05 no asigna a un ítem sin código el artículo del ítem anterior', function () {
    $enrich = new ReflectionMethod(PdfProcessorService::class, 'enrichItems');

    $items = $enrich->invoke(app(PdfProcessorService::class), [
        ['code' => 'ART-1', 'description' => 'Martillo', 'quantity' => 1],
        ['code' => '', 'description' => 'Otra cosa', 'quantity' => 1],
    ]);

    expect($items[0]['product_id'])->toBe($this->product->id);
    expect($items[1]['found'])->toBeFalse();
});

it('COM-05 avisa que falta la clave de IA sin llamar al servicio', function () {
    Http::fake();

    expect(fn () => app(GroqService::class)->chat([]))->toThrow(Exception::class, 'GROQ_API_KEY');

    Http::assertNothingSent();
});

it('COM-05 interpreta la respuesta de la IA, con o sin texto alrededor del JSON', function (string $reply, bool $valid) {
    config(['telegram-agents.groq.api_key' => 'clave-groq']);
    Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => $reply]]]])]);
    $process = new ReflectionMethod(PdfProcessorService::class, 'processWithCustomAPI');

    $result = $process->invoke(app(PdfProcessorService::class), 'Factura 0001-00000001');

    expect(isset($result['error']))->toBe(! $valid)
        ->and($result['items'][0]['code'] ?? null)->toBe($valid ? 'ABC' : null);
})->with([
    'JSON directo' => ['{"items":[{"code":"ABC","quantity":2}]}', true],
    'JSON dentro de texto' => ['Acá va: {"items":[{"code":"ABC","quantity":2}]} listo', true],
    'texto sin JSON' => ['no sé', false],
]);
