<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quote extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'pos_number',
        'voucher_letter',
        'quote_number',
        'tax_id',
        'date',
        'discount',
        'surcharge',
        'subtotal',
        'total',
        'expiration_date',
        'customer_id',
        'user_id',
        'sale_id',
        'active',
    ];

    protected $casts = [
        'date' => 'date',
        'expiration_date' => 'date',
        'tax_id' => 'string',
        'active' => 'boolean',
    ];

    /** El vendedor alcanza solo sus presupuestos; los demás roles, todos. */
    public function scopeVisibleTo($query, User $user)
    {
        return $query->when($user->isVendedor(), fn ($query) => $query->where('quotes.user_id', $user->id));
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_quotes')
            ->withPivot(['supplier_code', 'sku', 'name', 'unit', 'quantity', 'discount', 'tax_rate', 'unit_price', 'subtotal'])
            ->withTimestamps();
    }
}
