<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Setting extends Model
{
    public const ACTIVITY_LOG = 'empresa';

    /** Campos que se registran: nunca contraseñas, tokens ni claves. */
    public const ACTIVITY_FIELDS = ['tax_id', 'business_name', 'address', 'phone', 'email', 'zip_code', 'city_id', 'state_id', 'tax_status', 'gross_income_tax', 'activity_start_date', 'pos_number', 'afip_environment', 'trade_name', 'commercial_address', 'tagline', 'logo', 'default_ecommerce_warehouse_id', 'default_ecommerce_point_of_sale_id', 'shop_primary_color', 'shop_accent_color', 'auto_invoice_online', 'active'];

    use HasUuids, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'tax_id',
        'business_name',
        'address',
        'phone',
        'email',
        'zip_code',
        'city_id',
        'state_id',
        'tax_status',
        'gross_income_tax',
        'activity_start_date',
        'pos_number',
        'afip_environment',
        'trade_name',
        'commercial_address',
        'tagline',
        'logo',
        'mp_access_token',
        'mp_public_key',
        'mp_environment',
        'mp_webhook_secret',
        'default_ecommerce_warehouse_id',
        'default_ecommerce_point_of_sale_id',
        'shop_primary_color',
        'shop_accent_color',
        'auto_invoice_online',
        'active',
    ];

    protected $hidden = ['mp_webhook_secret'];

    protected $casts = [
        'mp_webhook_secret' => 'encrypted',
        'tax_id' => 'string',
        'zip_code' => 'string',
        'pos_number' => 'integer',
        'active' => 'boolean',
        'auto_invoice_online' => 'boolean',
    ];

    /** Monotributistas y exentos emiten siempre comprobante C, sin discriminar IVA. */
    public function issuesVoucherC(): bool
    {
        $status = strtolower(trim((string) $this->tax_status));

        return in_array($status, ['mo', 'ex'], true)
            || str_contains($status, 'monotribut')
            || str_contains($status, 'exento');
    }

    /**
     * El logo como data URI, listo para incrustar en un PDF. Devuelve null si no hay logo, si el archivo
     * falta o si el formato no se puede dibujar: el comprobante se genera igual, sin logo.
     * DomPDF no dibuja WebP, así que se convierte a PNG cuando GD puede.
     */
    public function logoDataUri(): ?string
    {
        $disk = Storage::disk('public');

        if (! $this->logo || ! $disk->exists($this->logo)) {
            return null;
        }

        $bytes = $disk->get($this->logo);
        $mime = $disk->mimeType($this->logo);

        if ($mime === 'image/webp') {
            $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;

            if (! $image) {
                return null;
            }

            ob_start();
            imagepng($image);
            $bytes = (string) ob_get_clean();
            $mime = 'image/png';
        }

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function state()
    {
        return $this->belongsTo(State::class);
    }

    public function defaultEcommerceWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'default_ecommerce_warehouse_id');
    }

    public function defaultEcommercePointOfSale()
    {
        return $this->belongsTo(PointOfSale::class, 'default_ecommerce_point_of_sale_id');
    }

    public function activityLabel(): string
    {
        return (string) $this->business_name;
    }
}
