<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id',
        'product_id',
        'quantity',
        'session_id',
    ];

    /**
     * Expone el precio online como `product.price` y descarta las listas
     * cargadas, para no enviar los demás precios (p. ej. mayorista) al front.
     */
    public function resolveProductPrice(): void
    {
        $this->product->setAttribute('price', $this->product->ecommerce_price);
        $this->product->unsetRelation('priceLists');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
