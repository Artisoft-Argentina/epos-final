<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SaleCondition;
use App\Enums\SaleType;
use App\Jobs\FinishOnlinePurchase;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

class MercadoPagoPaymentService
{
    public const REGISTERED = 'registered';

    public const DUPLICATE = 'duplicate';

    public const CREDITED = 'credited';

    public const CANCELLED = 'cancelled';

    public const IGNORED = 'ignored';

    private const CREDIT_LOG = 'mercadopago-credit';

    public function __construct(private readonly SaleService $sales) {}

    public function configure(): void
    {
        MercadoPagoConfig::setAccessToken((string) (Setting::first()?->mp_access_token ?: config('mercadopago.access_token')));
    }

    /** Clave secreta del webhook: la de la empresa, o la del entorno si no cargó una. */
    public function webhookSecret(): ?string
    {
        return Setting::first()?->mp_webhook_secret ?: config('mercadopago.webhook_secret') ?: null;
    }

    /**
     * Valida el encabezado x-signature (HMAC-SHA256 de "id:<id>;request-id:<id>;ts:<ts>;") con la clave secreta.
     * Sin clave configurada nunca es válida.
     */
    public function hasValidSignature(Request $request, string $dataId): bool
    {
        $secret = $this->webhookSecret();
        $parts = collect(explode(',', (string) $request->header('x-signature')))
            ->mapWithKeys(function (string $part) {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

                return [$key => $value];
            });

        if (! $secret || ! $parts->get('ts') || ! $parts->get('v1')) {
            return false;
        }

        $manifest = ($dataId !== '' ? 'id:'.Str::lower($dataId).';' : '')
            .($request->header('x-request-id') ? 'request-id:'.$request->header('x-request-id').';' : '')
            .'ts:'.$parts->get('ts').';';

        return hash_equals(hash_hmac('sha256', $manifest, $secret), (string) $parts->get('v1'));
    }

    /**
     * Procesa el aviso de un pago: consulta su estado real a MercadoPago y lo aplica a la venta.
     * Devuelve qué pasó (REGISTERED, DUPLICATE, CANCELLED o IGNORED).
     *
     * @throws \Throwable si MercadoPago no responde, para que el aviso se reintente
     */
    public function handlePayment(string $paymentId): string
    {
        $this->configure();

        try {
            $payment = (new PaymentClient)->get((int) $paymentId);
        } catch (MPApiException $e) {
            if ($e->getApiResponse()->getStatusCode() === 404) {
                return self::IGNORED;
            }

            throw $e;
        }

        $saleId = (string) $payment->external_reference;
        $sale = Str::isUuid($saleId) ? Sale::query()->find($saleId) : null;

        if (! $sale || $sale->sale_type !== SaleType::Ecommerce) {
            return self::IGNORED;
        }

        return match ($payment->status) {
            'approved' => $this->registerAndFollowUp($sale, $payment->id, (float) $payment->transaction_amount),
            'rejected', 'cancelled' => $this->cancelUnpaidSale($sale),
            default => self::IGNORED,
        };
    }

    /** Registra el cobro aprobado y, si era nuevo, encola lo que sigue (factura automática y email). */
    private function registerAndFollowUp(Sale $sale, int|string $paymentId, float $amount): string
    {
        $outcome = $this->registerApprovedPayment($sale, $paymentId, $amount);

        if ($outcome === self::REGISTERED) {
            $this->queueFollowUp($sale);
        }

        return $outcome;
    }

    /**
     * Encola la factura automática y el email de confirmación de una compra ya cobrada. Se llama después de
     * confirmar el pago y nunca lo rompe: si no se puede encolar, queda en el log.
     */
    public function queueFollowUp(Sale $sale): void
    {
        try {
            FinishOnlinePurchase::dispatch($sale->id);
        } catch (\Throwable $e) {
            Log::error('No se pudo encolar el cierre de la compra online', ['sale_id' => $sale->id, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Registra el cobro aprobado en la venta, una sola vez por pago de MercadoPago: la venta se bloquea y se
     * busca el ID del pago, así el checkout y el webhook (o dos avisos seguidos) no lo duplican.
     * Si la venta está cancelada, ya está cubierta por otros pagos o el importe no es el de la venta, no se le aplica:
     * el importe cobrado se suma al crédito del cliente (una sola vez por pago) y la venta no cambia.
     */
    public function registerApprovedPayment(Sale $sale, int|string $paymentId, float $amount): string
    {
        return DB::transaction(function () use ($sale, $paymentId, $amount) {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $note = SalePayment::mercadoPagoNote($paymentId);

            if ($sale->payments()->where('notes', $note)->exists()) {
                return self::DUPLICATE;
            }

            if ($sale->isCancelled() || abs($amount - (float) $sale->total) > 0.009 || $this->exceedsTotal($sale, $amount)) {
                return $this->creditCustomer($sale, $paymentId, $amount);
            }

            SalePayment::query()->create([
                'sale_id' => $sale->id,
                'amount' => $amount,
                'payment_method' => 'mercadopago',
                'payment_date' => now(),
                'notes' => $note,
                'user_id' => $sale->user_id,
            ]);

            $sale->sale_condition = SaleCondition::Cash;
            $sale->recalcPaymentStatus();

            return self::REGISTERED;
        });
    }

    /** Con otro pago ya registrado, este dejaría a la venta cobrada de más. */
    private function exceedsTotal(Sale $sale, float $amount): bool
    {
        return (float) $sale->payments()->sum('amount') + $amount - (float) $sale->total > 0.009;
    }

    /**
     * Un cobro que no se puede aplicar a su venta queda como crédito del cliente. El ID del pago queda en el registro
     * de actividad del cliente, que es lo que evita sumarlo dos veces. Se llama con la venta bloqueada.
     */
    private function creditCustomer(Sale $sale, int|string $paymentId, float $amount): string
    {
        $customer = Customer::query()->lockForUpdate()->findOrFail($sale->customer_id);

        if (Activity::query()->where('log_name', self::CREDIT_LOG)->where('subject_id', $customer->id)->where('properties->payment_id', (string) $paymentId)->exists()) {
            return self::DUPLICATE;
        }

        $customer->update(['credit' => round((float) $customer->credit + $amount, 2)]);
        activity(self::CREDIT_LOG)->performedOn($customer)
            ->withProperties(['payment_id' => (string) $paymentId, 'sale_id' => $sale->id, 'amount' => $amount])
            ->log('Pago de MercadoPago acreditado al cliente');

        Log::warning('Pago aprobado de MercadoPago acreditado como crédito del cliente', [
            'payment_id' => $paymentId,
            'sale_id' => $sale->id,
            'resultado' => self::CREDITED,
            'motivo' => $sale->isCancelled() ? 'venta cancelada' : 'importe distinto',
        ]);

        return self::CREDITED;
    }

    /** Un pago rechazado o cancelado anula la venta que sigue pendiente y sin cobros. */
    private function cancelUnpaidSale(Sale $sale): string
    {
        return DB::transaction(function () use ($sale) {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($sale->isCancelled() || $sale->payment_status !== PaymentStatus::Pending || $sale->payments()->exists()) {
                return self::IGNORED;
            }

            try {
                $this->sales->cancel($sale);
            } catch (RuntimeException $e) {
                Log::warning('No se pudo cancelar la venta de un pago rechazado', ['sale_id' => $sale->id, 'motivo' => $e->getMessage()]);

                return self::IGNORED;
            }

            return self::CANCELLED;
        });
    }
}
