<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Setting;
use App\Services\CreditNoteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class CreditNoteController extends Controller
{
    public function store(Request $request, Sale $sale, CreditNoteService $creditNoteService)
    {
        $this->ensureSaleVisible($sale);
        $data = $request->validate(['reason' => 'nullable|string|max:255']);

        try {
            $note = $creditNoteService->issue($sale, $request->user(), $data['reason'] ?? null);
        } catch (\Exception $e) {
            return redirect()->route('sales.show', $sale)->with('error', "No se pudo emitir la nota de crédito: {$e->getMessage()}");
        }

        return redirect()->route('sales.show', $sale)
            ->with('success', "Nota de crédito emitida en ARCA. CAE: {$note->cae}. La venta quedó cancelada.");
    }

    public function pdf(Sale $sale)
    {
        $this->ensureSaleVisible($sale);

        $note = $sale->creditNote;
        if (! $note?->isAuthorized()) {
            return redirect()->back()->with('error', 'La nota de crédito debe estar autorizada por ARCA');
        }

        // El PDF comparte la plantilla de la factura: se le pasan los datos de la nota como si fueran los del comprobante.
        $document = clone $sale->load(['customer', 'products']);
        $document->forceFill([
            'invoice_number' => $note->credit_note_number,
            'date' => $note->date,
            'cae' => $note->cae,
            'cae_expiration' => $note->cae_expiration,
            'voucher_code' => $note->voucher_code,
        ]);

        return Pdf::loadView('pdf.factura', [
            'factura' => $document,
            'empresa' => Setting::first(),
            'titulo' => 'NOTA DE CRÉDITO',
            'codigo' => str_pad((string) $note->voucher_code, 2, '0', STR_PAD_LEFT),
        ])->download("nota-credito-{$note->credit_note_number}.pdf");
    }
}
