<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
     * Expone el precio online como `product.price`, sin las demás listas.
     */
    public function resolveProductPrice(): void
    {
        $this->product->exposeEcommercePrice();
    }

    /**
     * Pasa el carrito de la sesión de un visitante al usuario que acaba de
     * iniciar sesión, sumando cantidades si ya tenía el mismo artículo.
     */
    public static function mergeSessionIntoUser(string $sessionId, string $userId): void
    {
        DB::transaction(function () use ($sessionId, $userId) {
            foreach (static::where('session_id', $sessionId)->whereNull('user_id')->get() as $item) {
                $existing = static::where('user_id', $userId)->where('product_id', $item->product_id)->first();

                if ($existing) {
                    $existing->increment('quantity', $item->quantity);
                    $item->delete();
                } else {
                    $item->update(['user_id' => $userId, 'session_id' => null]);
                }
            }
        });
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
