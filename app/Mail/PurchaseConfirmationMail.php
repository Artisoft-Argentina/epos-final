<?php

namespace App\Mail;

use App\Models\Sale;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Confirmación de una compra de la tienda online: solo lo que compró ese cliente. */
class PurchaseConfirmationMail extends Mailable
{
    /** Color de los botones cuando la empresa no eligió uno: el violeta de siempre de la tienda. */
    private const DEFAULT_COLOR = '#7c3aed';

    public function __construct(public string $saleId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Recibimos tu compra en '.$this->companyName());
    }

    public function content(): Content
    {
        $empresa = Setting::query()->first();

        return new Content(view: 'emails.purchase-confirmation', with: [
            'sale' => Sale::query()->with(['products', 'customer'])->findOrFail($this->saleId),
            'companyName' => $this->companyName(),
            'color' => $empresa?->shop_primary_color ?: self::DEFAULT_COLOR,
        ]);
    }

    private function companyName(): string
    {
        $empresa = Setting::query()->first();

        return $empresa?->trade_name ?: $empresa?->business_name ?: config('app.name');
    }
}
