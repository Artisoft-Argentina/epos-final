<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PriceList extends Model
{
    public const ACTIVITY_LOG = 'listas-precios';

    /** Campos que se registran: nunca contraseñas, tokens ni claves. */
    public const ACTIVITY_FIELDS = ['name', 'percentage', 'pricing_strategy', 'default_pos', 'default_ecommerce', 'active'];

    use HasUuids, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'percentage',
        'pricing_strategy',
        'default_pos',
        'default_ecommerce',
        'active',
    ];

    protected $casts = [
        'percentage' => 'decimal:2',
        'default_pos' => 'boolean',
        'default_ecommerce' => 'boolean',
        'active' => 'boolean',
    ];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'price_list_products')
            ->withPivot(['price', 'is_manual'])
            ->withTimestamps();
    }

    public function activityLabel(): string
    {
        return (string) $this->name;
    }
}
