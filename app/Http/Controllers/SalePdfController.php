<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class SalePdfController extends Controller
{
    public function generate(Sale $sale)
    {
        $this->ensureSaleVisible($sale);

        if (! $sale->cae) {
            return redirect()->back()->with('error', 'La factura debe estar autorizada por AFIP');
        }

        $empresa = Setting::first();

        $pdf = Pdf::loadView('pdf.factura', [
            'factura' => $sale->load(['customer', 'products']),
            'empresa' => $empresa,
        ]);

        return $pdf->download("factura-{$sale->invoice_number}.pdf");
    }

    /**
     * Recibo de la venta: comprobante no fiscal, independiente de la factura de ARCA.
     * Se muestra en el navegador para poder imprimirlo.
     */
    public function receipt(Sale $sale): Response|RedirectResponse
    {
        $this->ensureSaleVisible($sale);

        if ($sale->isCancelled()) {
            return redirect()->route('sales.show', $sale)->with('error', 'Una venta cancelada no tiene recibo.');
        }

        return $this->renderReceipt($sale)->stream($this->receiptFilename($sale));
    }

    /** Por ejemplo `recibo-B-0003-00000001-2026-12-29.pdf`: comprobante vigente y fecha de la venta. */
    private function receiptFilename(Sale $sale): string
    {
        $voucher = sprintf('%s-%04d-%08d', $sale->voucher_letter, $sale->pos_number, $sale->invoice_number);

        return "recibo-{$voucher}-{$sale->date->format('Y-m-d')}.pdf";
    }

    /** El papel es un parámetro para sumar otros formatos (por ejemplo media hoja) sin otra plantilla. */
    private function renderReceipt(Sale $sale, string $paper = 'a4', string $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        $sale->load(['customer.city', 'customer.state', 'user', 'products', 'payments']);

        return Pdf::loadView('pdf.sale-receipt', [
            'sale' => $sale,
            'company' => Setting::query()->with(['city', 'state'])->first(),
            'issuedAt' => now(),
        ])->setPaper($paper, $orientation);
    }
}
