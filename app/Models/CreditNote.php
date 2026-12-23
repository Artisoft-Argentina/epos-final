<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Nota de crédito total de una factura autorizada. Mientras no tiene CAE es un envío a ARCA sin
 * confirmar: el reintento verifica ese número antes de emitir otro.
 */
class CreditNote extends Model
{
    use HasUuids;

    protected $fillable = [
        'sale_id',
        'user_id',
        'pos_number',
        'voucher_code',
        'voucher_letter',
        'credit_note_number',
        'afip_voucher',
        'cae',
        'cae_expiration',
        'date',
        'total',
        'reason',
    ];

    protected $casts = [
        'date' => 'date',
        'cae_expiration' => 'date',
        'total' => 'decimal:2',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** ARCA ya la autorizó. */
    public function isAuthorized(): bool
    {
        return $this->cae !== null;
    }
}
