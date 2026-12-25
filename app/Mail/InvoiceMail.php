<?php

namespace App\Mail;

use App\Models\Sale;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** La factura autorizada de una venta, con su PDF adjunto, para el cliente. */
class InvoiceMail extends Mailable
{
    public function __construct(public string $saleId) {}

    public function envelope(): Envelope
    {
        $sale = $this->sale();

        return new Envelope(subject: "Factura {$sale->voucher_letter} {$this->number($sale)} - ".$this->companyName());
    }

    public function content(): Content
    {
        return new Content(view: 'emails.invoice', with: [
            'sale' => $this->sale(),
            'number' => $this->number($this->sale()),
            'companyName' => $this->companyName(),
        ]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $sale = $this->sale();
        $pdf = Pdf::loadView('pdf.factura', ['factura' => $sale, 'empresa' => Setting::query()->first()])->output();

        return [Attachment::fromData(fn () => $pdf, "factura-{$sale->invoice_number}.pdf")->withMime('application/pdf')];
    }

    private function sale(): Sale
    {
        return Sale::query()->with(['customer', 'products'])->findOrFail($this->saleId);
    }

    private function number(Sale $sale): string
    {
        return sprintf('%04d-%08d', $sale->pos_number, $sale->invoice_number);
    }

    private function companyName(): string
    {
        $company = Setting::query()->first();

        return $company?->trade_name ?: $company?->business_name ?: config('app.name');
    }
}
