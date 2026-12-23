<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    public const ACTIVITY_LOG = 'proveedores';

    /** Campos que se registran: nunca contraseñas, tokens ni claves. */
    public const ACTIVITY_FIELDS = ['business_name', 'tax_id', 'address', 'phone', 'email', 'active'];

    use HasUuids, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'business_name',
        'tax_id',
        'address',
        'phone',
        'email',
        'active',
    ];

    protected $casts = ['active' => 'boolean', 'tax_id' => 'string'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function activityLabel(): string
    {
        return (string) $this->business_name;
    }
}
