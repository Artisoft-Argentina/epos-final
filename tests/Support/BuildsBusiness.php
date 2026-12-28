<?php

namespace Tests\Support;

use App\Models\Category;
use App\Models\Customer;
use App\Models\PointOfSale;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SaleService;
use App\Services\StockMovementService;
use Database\Seeders\InitSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;

/**
 * Una empresa Responsable Inscripta con un punto de venta, un almacén y una lista
 * de precios, y lo necesario para venderle a un cliente. La usan los tests de los
 * casos de prueba, de navegador y Feature.
 */
trait BuildsBusiness
{
    public function seedBusiness(): void
    {
        $this->seed([RoleSeeder::class, InitSeeder::class, SettingsSeeder::class]);
        Setting::query()->first()->update([
            'business_name' => 'Empresa de Prueba', 'tax_id' => '30710955057', 'tax_status' => 'Responsable Inscripto',
        ]);
        PriceList::query()->create([
            'name' => 'Mostrador', 'percentage' => 50, 'pricing_strategy' => 'list', 'active' => true,
            'default_pos' => true, 'default_ecommerce' => true,
        ]);
    }

    public function signIn(string $role): User
    {
        $user = User::factory()->create([
            'point_of_sale_id' => $role === 'vendedor' ? PointOfSale::getDefault()->id : null,
        ])->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    /** @param  array<string, mixed>  $attributes */
    public function createCustomer(array $attributes = []): Customer
    {
        return Customer::query()->create([
            'business_name' => 'Ferretería Sur', 'person_type' => 'fisica', 'dni' => '30111222',
            'tax_status' => 'Consumidor Final', 'active' => true, ...$attributes,
        ]);
    }

    /**
     * Artículo a la venta, con stock en el almacén principal.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createProduct(int $stock = 10, float $price = 1500, array $attributes = []): Product
    {
        $product = Product::query()->create([
            'sku' => 'MAR-1', 'name' => 'Martillo', 'unit' => 'Unidad', 'cost' => 1000, 'tax_rate' => 21, 'min_stock' => 0,
            'category_id' => Category::query()->firstOrCreate(['name' => 'Herramientas'])->id,
            'active' => true, 'published' => true, ...$attributes,
        ]);
        PriceList::query()->first()->products()->syncWithoutDetaching([$product->id => ['price' => $price, 'is_manual' => false]]);

        if ($stock > 0) {
            app(StockMovementService::class)->record(
                Stock::forProductInWarehouse($product->id, Warehouse::isDefault()->value('id')),
                StockMovement::TYPE_PURCHASE_ENTRY,
                $stock,
            );
        }

        return $product;
    }

    /**
     * Venta de un artículo ya registrada, por la misma vía que usa el POS.
     *
     * @param  array<string, mixed>  $data
     */
    public function createSale(User $user, Customer $customer, Product $product, int $quantity = 1, array $data = []): Sale
    {
        return app(SaleService::class)->create([
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => $quantity, 'price' => 1500]],
            'price_list_id' => PriceList::query()->value('id'),
            'payment_method' => 'efectivo',
            'payment_amount' => 0,
            'auto_delivery' => true,
            ...$data,
        ], $user)->fresh();
    }

    public function stockOf(Product $product, ?Warehouse $warehouse = null): int
    {
        return (int) Stock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id ?? Warehouse::isDefault()->value('id'))
            ->value('quantity');
    }
}
