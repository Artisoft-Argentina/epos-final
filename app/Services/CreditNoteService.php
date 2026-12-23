<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Sale;
use App\Models\User;
use App\Services\Afip\AfipConnectionException;
use App\Services\Afip\AfipWebService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Anula una factura autorizada con una nota de crédito por el total. ARCA la numera aparte de las facturas;
 * recién con su CAE la venta queda sin efecto (stock repuesto, lo pagado acreditado y venta cancelada).
 */
class CreditNoteService
{
    public function __construct(
        private readonly AfipService $afipService,
        private readonly SaleService $saleService,
    ) {}

    public function issue(Sale $sale, User $user, ?string $reason = null): CreditNote
    {
        try {
            // Comparte el lock de las facturas: ARCA numera por punto de venta y se emite de a un comprobante.
            return Cache::lock("afip-authorize:{$sale->pos_number}", 180)
                ->block(15, fn () => $this->send($sale->id, $user, $reason));
        } catch (LockTimeoutException) {
            throw new RuntimeException('Hay otro comprobante autorizándose. Probá de nuevo en unos segundos.');
        }
    }

    private function send(string $saleId, User $user, ?string $reason): CreditNote
    {
        $sale = Sale::with(['customer', 'products', 'creditNote'])->findOrFail($saleId);
        $this->ensureCanIssue($sale);

        $webService = new AfipWebService;
        $pending = $sale->creditNote;

        if ($pending) {
            $previous = $this->findPreviousAuthorization($pending, $webService);
            if ($previous) {
                return $this->storeAuthorization($pending, $previous);
            }
        }

        $voucher = $this->afipService->buildCreditNoteVoucher($sale);
        $number = $webService->ultimoComprobante($voucher['PtoVta'], $voucher['CbteTipo']) + 1;
        $note = $this->markAsSent($sale, $voucher, $number, $user, $reason);

        try {
            $result = $webService->solicitarCae($voucher, $number);
        } catch (AfipConnectionException) {
            // Pudo haberse emitido: el envío queda registrado y el reintento lo verifica.
            throw new RuntimeException('ARCA no confirmó el resultado y la nota de crédito pudo haber quedado emitida. Volvé a emitirla: antes se verifica si ya tiene CAE.');
        } catch (\Exception $e) {
            $note->delete();
            throw $e;
        }

        return $this->storeAuthorization($note, $result);
    }

    private function ensureCanIssue(Sale $sale): void
    {
        if (! $sale->cae || ! $sale->afip_authorized) {
            throw new RuntimeException('Solo se puede emitir una nota de crédito de una factura autorizada en ARCA.');
        }
        if ($sale->isCancelled()) {
            throw new RuntimeException('La venta está cancelada.');
        }
        if ($sale->creditNote?->isAuthorized()) {
            throw new RuntimeException('La factura ya tiene una nota de crédito.');
        }
    }

    /**
     * Deja registrado qué número se envió antes de enviarlo. Con la venta bloqueada, dos pedidos
     * simultáneos no crean dos notas.
     *
     * @param  array<string, mixed>  $voucher
     */
    private function markAsSent(Sale $sale, array $voucher, int $number, User $user, ?string $reason): CreditNote
    {
        return DB::transaction(function () use ($sale, $voucher, $number, $user, $reason) {
            $current = Sale::with('creditNote')->lockForUpdate()->findOrFail($sale->id);
            $this->ensureCanIssue($current);

            return CreditNote::query()->updateOrCreate(['sale_id' => $sale->id], [
                'user_id' => $user->id,
                'pos_number' => $voucher['PtoVta'],
                'voucher_code' => $voucher['CbteTipo'],
                'voucher_letter' => $sale->voucher_letter,
                'afip_voucher' => "{$voucher['CbteTipo']}-{$voucher['PtoVta']}-{$number}-{$voucher['DocNro']}",
                'date' => now()->toDateString(),
                'total' => $voucher['ImpTotal'],
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Busca en ARCA la nota de un envío que quedó sin respuesta. Con otro total o documento, o con un CAE
     * que ya es de otro comprobante, es de otro sistema: el envío no llegó.
     *
     * @return array{cae: string, vencimiento_cae: string, numero: int}|null
     */
    private function findPreviousAuthorization(CreditNote $note, AfipWebService $webService): ?array
    {
        if (! $note->afip_voucher) {
            return null;
        }

        [$type, $pos, $number, $document] = array_map('intval', explode('-', $note->afip_voucher));
        $found = $webService->consultarComprobante($pos, $type, $number);

        if (! $found
            || Sale::withTrashed()->where('cae', $found['cae'])->exists()
            || CreditNote::query()->where('cae', $found['cae'])->exists()
            || abs($found['total'] - (float) $note->total) >= 0.01
            || $found['doc_nro'] !== $document) {
            return null;
        }

        return $found;
    }

    /**
     * Guarda el CAE y deja la venta sin efecto en la misma transacción: si algo falla, la nota queda
     * pendiente y el reintento la completa sin emitir otra.
     *
     * @param  array{cae: string, vencimiento_cae: string, numero: int}  $result
     */
    private function storeAuthorization(CreditNote $note, array $result): CreditNote
    {
        return DB::transaction(function () use ($note, $result) {
            $sale = Sale::lockForUpdate()->findOrFail($note->sale_id);

            $note->update([
                'credit_note_number' => $result['numero'],
                'cae' => $result['cae'],
                'cae_expiration' => CarbonImmutable::createFromFormat('!Ymd', $result['vencimiento_cae']),
            ]);

            $this->saleService->reverseSale($sale, "Reversión por nota de crédito {$note->voucher_letter} ".str_pad((string) $note->pos_number, 4, '0', STR_PAD_LEFT).'-'.str_pad((string) $result['numero'], 8, '0', STR_PAD_LEFT));

            return $note;
        });
    }
}
