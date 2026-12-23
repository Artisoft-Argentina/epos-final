<?php

namespace App\Jobs;

use App\Mail\PurchaseConfirmationMail;
use App\Models\Sale;
use App\Models\Setting;
use App\Services\AfipService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Lo que sigue a un pago aprobado de la tienda: factura automática (si la empresa la activó) y email de
 * confirmación. Corre fuera del pago y nunca lo rompe: si algo falla lo registra y reintenta, pero la
 * venta ya está paga.
 */
class FinishOnlinePurchase implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $saleId) {}

    public function handle(AfipService $afip): void
    {
        try {
            $sale = Sale::query()->find($this->saleId);

            if (! $sale || $sale->isCancelled()) {
                return;
            }

            $this->invoice($sale, $afip);
            $this->confirm($sale);
        } catch (Throwable $e) {
            Log::error('No se pudo terminar la compra online', ['sale_id' => $this->saleId, 'message' => $e->getMessage()]);

            if ($this->attempts() < $this->tries) {
                $this->release(60 * $this->attempts());
            }
        }
    }

    /** Pide el CAE solo si la empresa lo activó. Si ARCA falla, la venta queda pagada y sin CAE, para autorizarla a mano. */
    private function invoice(Sale $sale, AfipService $afip): void
    {
        if (! Setting::query()->value('auto_invoice_online') || $sale->cae || $sale->afip_authorized) {
            return;
        }

        $result = $afip->autorizarFactura($sale);

        if (! $result['success']) {
            Log::warning('No se pudo facturar la compra online', ['sale_id' => $sale->id, 'motivo' => $result['error'] ?? 'desconocido']);
        }
    }

    /** Una sola vez por compra: se reserva el envío antes de mandarlo y se libera si falla. */
    private function confirm(Sale $sale): void
    {
        $email = $sale->customer?->email;

        if (blank($email)) {
            return;
        }

        $claimed = Sale::query()->whereKey($sale->id)->whereNull('confirmation_sent_at')->update(['confirmation_sent_at' => now()]);

        if (! $claimed) {
            return;
        }

        try {
            Mail::to($email)->send(new PurchaseConfirmationMail($sale->id));
        } catch (Throwable $e) {
            Sale::query()->whereKey($sale->id)->update(['confirmation_sent_at' => null]);

            throw $e;
        }
    }
}
