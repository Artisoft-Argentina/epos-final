<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\PointOfSale;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\Functions\CreateSaleFunction;
use App\Services\SaleService;
use Database\Seeders\InitSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, InitSeeder::class, SettingsSeeder::class]);
    Setting::first()->update(['tax_status' => 'Monotributo']);
    PointOfSale::getDefault()->update(['next_invoice_number_a' => 5, 'next_invoice_number_b' => 6, 'next_invoice_number_c' => 28]);

    $this->user = User::factory()->create()->assignRole('superadmin');
    $this->actingAs($this->user);

    $this->customer = Customer::create(['business_name' => 'Cliente', 'person_type' => 'juridica', 'tax_id' => '30678901236', 'tax_status' => 'RI', 'active' => true]);
    $this->product = Product::create([
        'sku' => 'ART-1', 'name' => 'Martillo', 'unit' => 'UN', 'cost' => 100, 'tax_rate' => 21,
        'min_stock' => 0, 'category_id' => Category::create(['name' => 'General'])->id, 'active' => true,
    ]);
    $this->priceList = PriceList::create(['name' => 'POS', 'percentage' => 0, 'pricing_strategy' => 'list', 'active' => true, 'default_pos' => true, 'default_ecommerce' => false]);
});

it('numera la venta con el contador de comprobantes C', function () {
    $sale = app(SaleService::class)->create([
        'customer_id' => $this->customer->id,
        'price_list_id' => $this->priceList->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 150, 'delivery_mode' => 'pending']],
        'payment_method' => 'cash',
        'payment_amount' => 0,
    ], $this->user);

    expect($sale)->voucher_letter->toBe('C')->invoice_number->toBe(28);
    expect(PointOfSale::getDefault())
        ->next_invoice_number_a->toBe(5)
        ->next_invoice_number_b->toBe(6)
        ->next_invoice_number_c->toBe(29);
});

it('el POS sabe que la empresa emite comprobante C', function (string $status, bool $expected) {
    Setting::first()->update(['tax_status' => $status]);

    $this->get(route('sales.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('issuesVoucherC', $expected));
})->with([['Monotributo', true], ['Responsable Inscripto', false]]);

it('la venta creada desde Telegram lleva letra C', function () {
    $this->product->priceLists()->attach($this->priceList->id, ['price' => 150, 'is_manual' => false]);

    $result = CreateSaleFunction::execute([
        'cliente_id' => $this->customer->id,
        'items' => [['articulo_id' => $this->product->id, 'cantidad' => 1]],
    ], $this->user);

    expect($result['success'])->toBeTrue($result['message'])
        ->and(Sale::find($result['factura_id']))->voucher_letter->toBe('C')->invoice_number->toBe(28);
});

it('el presupuesto convertido lleva letra C', function () {
    $quote = Quote::create([
        'pos_number' => 1, 'voucher_letter' => 'P', 'quote_number' => 1, 'tax_id' => '30678901236', 'date' => now()->toDateString(),
        'discount' => 0, 'surcharge' => 0, 'subtotal' => 150, 'total' => 150,
        'customer_id' => $this->customer->id, 'user_id' => $this->user->id,
    ]);

    $this->post(route('quotes.convert-to-sale', $quote))->assertSessionHas('success');

    expect(Sale::sole()->voucher_letter)->toBe('C');
});
