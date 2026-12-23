<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    public const ACTIVITY_LOG = 'clientes';

    /** Campos que se registran: nunca contraseñas, tokens ni claves. */
    public const ACTIVITY_FIELDS = ['user_id', 'business_name', 'fantasy_name', 'person_type', 'tax_id', 'dni', 'phone', 'cellphone', 'email', 'address', 'zip_code', 'city_id', 'state_id', 'tax_status', 'fiscal_name', 'fiscal_address', 'notes', 'credit', 'active'];

    /** Condiciones IVA válidas: definen la letra de la factura. Los códigos cortos son datos ya guardados. */
    public const TAX_STATUSES = ['Responsable Inscripto', 'Monotributo', 'Exento', 'Consumidor Final', 'RI', 'MO', 'EX', 'CF'];

    use HasUuids, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'user_id',
        'business_name',
        'fantasy_name',
        'person_type',
        'tax_id',
        'dni',
        'phone',
        'cellphone',
        'email',
        'address',
        'zip_code',
        'city_id',
        'state_id',
        'tax_status',
        'fiscal_name',
        'fiscal_address',
        'notes',
        'credit',
        'active',
    ];

    protected $casts = [
        'tax_id' => 'string',
        'dni' => 'string',
        'credit' => 'decimal:2',
        'active' => 'boolean',
    ];

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function state()
    {
        return $this->belongsTo(State::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    public function activityLabel(): string
    {
        return (string) $this->business_name;
    }
}
