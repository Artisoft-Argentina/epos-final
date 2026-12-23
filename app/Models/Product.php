<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    public const ACTIVITY_LOG = 'articulos';

    /** Campos que se registran: nunca contraseñas, tokens ni claves. */
    public const ACTIVITY_FIELDS = ['supplier_code', 'sku', 'ean', 'name', 'description', 'unit', 'cost', 'markup_percent', 'tax_rate', 'min_stock', 'brand_id', 'category_id', 'supplier_id', 'barcode', 'active', 'published'];

    use HasUuids, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'supplier_code',
        'sku',
        'ean',
        'name',
        'description',
        'unit',
        'cost',
        'markup_percent',
        'tax_rate',
        'min_stock',
        'brand_id',
        'category_id',
        'supplier_id',
        'barcode',
        'qr_code',
        'active',
        'published',
    ];

    protected $casts = [
        'cost' => 'decimal:2',
        'markup_percent' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'active' => 'boolean',
        'published' => 'boolean',
    ];

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published', true);
    }

    /** A la venta en la tienda: publicado y no dado de baja. */
    public function scopeOnSale(Builder $query): Builder
    {
        return $query->where('published', true)->where('active', true);
    }

    public function isOnSale(): bool
    {
        return $this->published && $this->active;
    }

    /**
     * Expone el precio online como `price` y descarta las listas cargadas,
     * para no enviar los demás precios (p. ej. mayorista) al front.
     */
    public function exposeEcommercePrice(): static
    {
        $this->setAttribute('price', $this->ecommerce_price);
        $this->unsetRelation('priceLists');

        return $this;
    }

    /** Suma de las unidades del artículo en todos los almacenes (0 si no tiene registros). */
    private const TOTAL_STOCK_SQL = '(select coalesce(sum(stocks.quantity), 0) from stocks where stocks.product_id = products.id)';

    public function scopeWithStockTotal(Builder $query): Builder
    {
        return $query->select('products.*')->selectRaw(self::TOTAL_STOCK_SQL.' as stock_total');
    }

    /** Con unidades, pero en el mínimo o por debajo, sumando todos los almacenes. */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereRaw(self::TOTAL_STOCK_SQL.' > 0')->whereRaw(self::TOTAL_STOCK_SQL.' <= products.min_stock');
    }

    /** Sin una sola unidad en ningún almacén. */
    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->whereRaw(self::TOTAL_STOCK_SQL.' <= 0');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function (Builder $q) use ($term) {
            $q->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($term).'%'])
                ->orWhereRaw('LOWER(sku) LIKE ?', ['%'.strtolower($term).'%'])
                ->orWhereRaw('LOWER(ean) LIKE ?', ['%'.strtolower($term).'%']);
        });
    }

    public function scopeByCategory(Builder $query, string $categoryId): Builder
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeByBrand(Builder $query, string $brandId): Builder
    {
        return $query->where('brand_id', $brandId);
    }

    public function scopeBySupplier(Builder $query, string $supplierId): Builder
    {
        return $query->where('supplier_id', $supplierId);
    }

    // ─── Relations ────────────────────────────────────────────────────────────

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function priceLists(): BelongsToMany
    {
        return $this->belongsToMany(PriceList::class, 'price_list_products')
            ->withPivot(['price', 'is_manual'])
            ->withTimestamps();
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function stock(): HasOne
    {
        return $this->hasOne(Stock::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    // ─── Accessors ────────────────────────────────────────────────────────────

    /**
     * Precio de venta en el mostrador: lista `default_pos`; si no hay, la primera.
     */
    public function getSalePriceAttribute(): float
    {
        $list = $this->priceLists->firstWhere('default_pos', true)
             ?? $this->priceLists->first();

        return $list ? (float) $list->pivot->price : 0.0;
    }

    /**
     * Precio de venta online: lista `default_ecommerce`; si no hay, la del POS.
     */
    public function getEcommercePriceAttribute(): float
    {
        $list = $this->priceLists->firstWhere('default_ecommerce', true)
             ?? $this->priceLists->firstWhere('default_pos', true)
             ?? $this->priceLists->first();

        return $list ? (float) $list->pivot->price : 0.0;
    }

    /**
     * Código a usar para generar el barcode:
     * EAN/GTIN si existe, sino SKU interno.
     */
    public function getBarcodeValueAttribute(): string
    {
        return $this->ean ?? $this->sku;
    }

    public function activityLabel(): string
    {
        return (string) $this->name;
    }
}
