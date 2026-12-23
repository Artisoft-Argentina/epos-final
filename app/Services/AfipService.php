<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\Setting;
use App\Services\Afip\AfipConnectionException;
use App\Services\Afip\AfipWebService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AfipService
{
    /** Letra → código de comprobante de ARCA. */
    private const VOUCHER_TYPES = ['A' => 1, 'B' => 6, 'C' => 11];

    /** Letra → código de nota de crédito de ARCA. */
    private const CREDIT_NOTE_TYPES = ['A' => 3, 'B' => 8, 'C' => 13];

    private const DOC_CUIT = 80;

    private const DOC_DNI = 96;

    private const DOC_NONE = 99;

    /** Alícuota de IVA → código de ARCA. */
    private const TAX_RATE_IDS = ['0' => 3, '10.5' => 4, '21' => 5, '27' => 6, '5' => 8, '2.5' => 9];

    /**
     * Pide el CAE de una venta.
     *
     * @return array{success: bool, cae?: string, vencimiento_cae?: string, message?: string, error?: string}
     */
    public function autorizarFactura(Sale $factura): array
    {
        try {
            $this->ensureCanAuthorize($factura);

            // ARCA exige numeración correlativa por punto de venta: se autoriza de a una.
            $sale = Cache::lock("afip-authorize:{$factura->pos_number}", 180)
                ->block(15, fn () => $this->authorize($factura->fresh(['customer', 'products'])));
        } catch (LockTimeoutException) {
            return ['success' => false, 'error' => 'Hay otra factura autorizándose. Probá de nuevo en unos segundos.'];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }

        $factura->refresh();

        return [
            'success' => true,
            'cae' => $sale->cae,
            'vencimiento_cae' => $sale->cae_expiration->format('Y-m-d'),
            'message' => 'Factura autorizada correctamente',
        ];
    }

    private function authorize(Sale $sale): Sale
    {
        $this->ensureCanAuthorize($sale);

        $webService = new AfipWebService;

        if ($sale->hasUnconfirmedAuthorization()) {
            $previous = $this->findPreviousAuthorization($sale, $webService);
            if ($previous) {
                return $this->storeAuthorization($sale, $previous);
            }
        }

        $voucher = $this->buildVoucher($sale);
        $number = $webService->ultimoComprobante($voucher['PtoVta'], $voucher['CbteTipo']) + 1;
        $this->markAsSent($sale, $voucher, $number);

        try {
            $result = $webService->solicitarCae($voucher, $number);
        } catch (AfipConnectionException) {
            // Pudo haberse emitido: la marca queda puesta y el reintento lo verifica.
            throw new RuntimeException('ARCA no confirmó el resultado y la factura pudo haber quedado emitida. Volvé a autorizarla: antes de emitir se verifica si ya tiene CAE.');
        } catch (\Exception $e) {
            $sale->update(['afip_voucher' => null]);
            throw $e;
        }

        return $this->storeAuthorization($sale, [...$result, 'tipo' => $voucher['CbteTipo']]);
    }

    private function ensureCanAuthorize(Sale $sale): void
    {
        if ($sale->cae || $sale->afip_authorized) {
            throw new RuntimeException("La factura ya está autorizada (CAE {$sale->cae}).");
        }
        if ($sale->isCancelled()) {
            throw new RuntimeException('No se puede autorizar una venta cancelada.');
        }
    }

    /**
     * Deja registrado qué número y documento se enviaron antes de enviarlos. El lock de la fila
     * evita que la venta se cancele o edite en el medio.
     *
     * @param  array<string, mixed>  $voucher
     */
    private function markAsSent(Sale $sale, array $voucher, int $number): void
    {
        DB::transaction(function () use ($sale, $voucher, $number) {
            $current = Sale::lockForUpdate()->findOrFail($sale->id);
            $this->ensureCanAuthorize($current);

            if ((float) $current->total !== (float) $sale->total) {
                throw new RuntimeException('La venta cambió mientras se autorizaba. Probá de nuevo.');
            }

            $sale->update(['afip_voucher' => "{$voucher['CbteTipo']}-{$voucher['PtoVta']}-{$number}-{$voucher['DocNro']}"]);
        });
    }

    /**
     * Busca en ARCA el comprobante de un envío que quedó sin respuesta.
     * Se compara con lo que se envió: el cliente pudo cambiar después.
     *
     * @return array{cae: string, vencimiento_cae: string, numero: int, tipo: int}|null
     */
    private function findPreviousAuthorization(Sale $sale, AfipWebService $webService): ?array
    {
        [$type, $pos, $number, $document] = array_map('intval', explode('-', $sale->afip_voucher));

        $found = $webService->consultarComprobante($pos, $type, $number);

        // Si el CAE ya es de otra venta, el envío no llegó y ese número se reutilizó.
        if (! $found || Sale::withTrashed()->where('cae', $found['cae'])->exists()) {
            return null;
        }

        // Con otros datos es de otro sistema que factura en el mismo punto de venta: el envío no llegó.
        if (abs($found['total'] - (float) $sale->total) >= 0.01 || $found['doc_nro'] !== $document) {
            return null;
        }

        return [...$found, 'tipo' => $type];
    }

    /** @param  array{cae: string, vencimiento_cae: string, numero: int, tipo: int}  $result */
    private function storeAuthorization(Sale $sale, array $result): Sale
    {
        $sale->update([
            'invoice_number' => $result['numero'],
            'voucher_code' => $result['tipo'],
            'voucher_letter' => array_search($result['tipo'], self::VOUCHER_TYPES, true),
            'cae' => $result['cae'],
            'cae_expiration' => CarbonImmutable::createFromFormat('!Ymd', $result['vencimiento_cae']),
            'afip_authorized' => true,
        ]);

        return $sale;
    }

    /**
     * Nota de crédito por el total de una factura autorizada: misma letra, mismo cliente e importes, con el
     * comprobante original asociado.
     *
     * @return array<string, mixed>
     */
    public function buildCreditNoteVoucher(Sale $sale): array
    {
        $voucher = $this->buildVoucher($sale, $sale->voucher_letter);
        $voucher['CbteTipo'] = self::CREDIT_NOTE_TYPES[$sale->voucher_letter];
        $voucher['CbteFch'] = now()->format('Ymd');
        $voucher['CbtesAsoc'] = [[
            'Tipo' => (int) $sale->voucher_code,
            'PtoVta' => (int) $sale->pos_number,
            'Nro' => (int) $sale->invoice_number,
            'Cuit' => preg_replace('/\D/', '', (string) Setting::first()?->tax_id),
            'CbteFch' => $sale->date->format('Ymd'),
        ]];

        return $voucher;
    }

    /** @return array<string, mixed> */
    private function buildVoucher(Sale $sale, ?string $letter = null): array
    {
        $total = round((float) $sale->total, 2);
        if ($total <= 0) {
            throw new RuntimeException('El total de la venta debe ser mayor a 0.');
        }

        $letter ??= Sale::resolveVoucherLetter($sale->customer, Setting::first());
        [$docType, $docNumber] = $this->customerDocument($sale);

        if ($letter === 'A' && $docType !== self::DOC_CUIT) {
            throw new RuntimeException('Para emitir factura A el cliente necesita un CUIT válido. Completalo en su ficha.');
        }

        if ($sale->products->isEmpty()) {
            throw new RuntimeException('La venta no tiene artículos para facturar.');
        }

        // El comprobante C no discrimina IVA: el neto es el total y no lleva alícuotas.
        $taxes = $letter === 'C' ? [] : $this->taxBreakdown($sale, $total);

        return [
            'PtoVta' => (int) $sale->pos_number,
            'CbteTipo' => self::VOUCHER_TYPES[$letter],
            'Concepto' => 1,
            'DocTipo' => $docType,
            'DocNro' => $docNumber,
            'CbteFch' => $sale->date->format('Ymd'),
            'ImpTotal' => $total,
            'ImpTotConc' => 0,
            'ImpNeto' => $letter === 'C' ? $total : round(array_sum(array_column($taxes, 'BaseImp')), 2),
            'ImpOpEx' => 0,
            'ImpTrib' => 0,
            'ImpIVA' => round(array_sum(array_column($taxes, 'Importe')), 2),
            'MonId' => 'PES',
            'MonCotiz' => 1,
            'CondicionIVAReceptor' => $this->customerTaxCondition($sale->customer?->tax_status),
            'Iva' => $taxes,
        ];
    }

    /** @return array{0: int, 1: int} Tipo y número de documento para ARCA. */
    private function customerDocument(Sale $sale): array
    {
        $taxId = preg_replace('/\D/', '', (string) $sale->customer?->tax_id);
        if (strlen($taxId) === 11) {
            return [self::DOC_CUIT, (int) $taxId];
        }

        // Algunos clientes tienen el DNI cargado en el campo de CUIT.
        foreach ([preg_replace('/\D/', '', (string) $sale->customer?->dni), $taxId] as $dni) {
            if (in_array(strlen($dni), [7, 8], true)) {
                return [self::DOC_DNI, (int) $dni];
            }
        }

        return [self::DOC_NONE, 0];
    }

    /** Acepta los códigos cortos (RI/MO/EX/CF) y los textos del formulario. */
    private function customerTaxCondition(?string $status): int
    {
        $status = strtolower(trim((string) $status));

        return match (true) {
            $status === 'ri', str_contains($status, 'responsable inscripto') => 1,
            $status === 'mo', str_contains($status, 'monotribut') => 6,
            $status === 'ex', str_contains($status, 'exento') => 4,
            default => 5,
        };
    }

    /**
     * IVA por alícuota. Los precios incluyen IVA; el recargo y el descuento de la
     * venta se reparten entre las alícuotas según su peso, así neto + IVA = total.
     *
     * @return list<array{Id: int, BaseImp: float, Importe: float}>
     */
    private function taxBreakdown(Sale $sale, float $total): array
    {
        $grossByRate = [];
        foreach ($sale->products as $product) {
            $rate = (string) (float) $product->pivot->tax_rate;
            if (! isset(self::TAX_RATE_IDS[$rate])) {
                throw new RuntimeException("«{$product->pivot->name}» tiene una alícuota de IVA que ARCA no acepta ({$rate}%).");
            }
            $grossByRate[$rate] = ($grossByRate[$rate] ?? 0) + (float) $product->pivot->subtotal;
        }

        $gross = array_sum($grossByRate);
        if ($gross <= 0) {
            throw new RuntimeException('La venta no tiene artículos para facturar.');
        }

        // La de mayor importe va última y absorbe el redondeo.
        asort($grossByRate);
        $largest = array_key_last($grossByRate);
        $remaining = $total;
        $taxes = [];

        foreach ($grossByRate as $rate => $amount) {
            $share = $rate === $largest ? round($remaining, 2) : round($amount * $total / $gross, 2);
            $remaining -= $share;
            if ($share <= 0) {
                continue;
            }

            $net = round($share / (1 + (float) $rate / 100), 2);
            $taxes[] = [
                'Id' => self::TAX_RATE_IDS[$rate],
                'BaseImp' => $net,
                'Importe' => round($share - $net, 2),
            ];
        }

        return $taxes;
    }

    public function consultarDatosFiscales($cuit)
    {
        try {
            $cuitLimpio = preg_replace('/[^0-9]/', '', $cuit);

            if (strlen($cuitLimpio) !== 11 && strlen($cuitLimpio) !== 8) {
                return ['success' => false, 'error' => 'Debe ingresar un CUIT (11 dígitos) o DNI (8 dígitos)'];
            }

            \Log::info('AFIP: Iniciando consulta de padrón', ['cuit' => $cuitLimpio]);

            // Intentar primero con API pública (más confiable y sin autenticación)
            try {
                // API pública
                $url = "https://soa.afip.gob.ar/sr-padron/v2/persona/{$cuitLimpio}";

                try {
                    $respuesta = Http::timeout(10)->get($url);
                    $httpCode = $respuesta->status();
                    $response = $respuesta->body();
                } catch (ConnectionException) {
                    $httpCode = 0;
                    $response = '';
                }

                \Log::info('AFIP: Respuesta API pública', [
                    'http_code' => $httpCode,
                    'response_length' => strlen($response),
                ]);

                if ($httpCode === 200 && $response) {
                    $data = json_decode($response, true);

                    if (isset($data['datosGenerales'])) {
                        $datosGenerales = $data['datosGenerales'];
                        $domicilio = $datosGenerales['domicilioFiscal'] ?? [];

                        $razonSocial = '';
                        if (! empty($datosGenerales['razonSocial'])) {
                            $razonSocial = $datosGenerales['razonSocial'];
                        } elseif (! empty($datosGenerales['nombre']) && ! empty($datosGenerales['apellido'])) {
                            $razonSocial = trim($datosGenerales['apellido'].', '.$datosGenerales['nombre']);
                        }

                        \Log::info('AFIP: Datos obtenidos de API pública', ['razon_social' => $razonSocial]);

                        return [
                            'success' => true,
                            'data' => [
                                'razonsocial' => $razonSocial,
                                'direccion' => $domicilio['direccion'] ?? '',
                                'localidad' => $domicilio['localidad'] ?? '',
                                'provincia' => $domicilio['descripcionProvincia'] ?? '',
                                'provincia_id_afip' => $domicilio['idProvincia'] ?? null,
                                'codigopostal' => $domicilio['codPostal'] ?? '',
                                'condicioniva' => $this->determinarCondicionIvaPublica($data),
                            ],
                        ];
                    }
                }

                \Log::warning('AFIP: API pública no devolvió datos válidos, intentando WebService autenticado');

                // Fallback a WebService autenticado
                $afipWS = new AfipWebService;
                $datos = $afipWS->consultarPadron($cuitLimpio);

                \Log::info('AFIP: Consulta exitosa con AfipWebService', ['datos' => $datos]);

                return [
                    'success' => true,
                    'data' => $datos,
                ];

            } catch (\Exception $e) {
                \Log::error('AFIP: Error en consulta', ['error' => $e->getMessage()]);

                return ['success' => false, 'error' => 'No se pudieron obtener los datos de AFIP: '.$e->getMessage()];
            }

        } catch (\Exception $e) {
            \Log::error('AFIP: Error general', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'Error al consultar AFIP: '.$e->getMessage()];
        }
    }

    private function determinarCondicionIvaPublica($data)
    {
        // Verificar monotributo
        if (isset($data['datosMonotributo']['actividadMonotributista'])) {
            foreach ($data['datosMonotributo']['actividadMonotributista'] as $actividad) {
                if (isset($actividad['estado']) && $actividad['estado'] === 'ACTIVO') {
                    return 'Monotributo';
                }
            }
        }

        // Verificar régimen general
        if (isset($data['datosRegimenGeneral']['impuesto'])) {
            foreach ($data['datosRegimenGeneral']['impuesto'] as $impuesto) {
                if ($impuesto['idImpuesto'] == 30 && $impuesto['estado'] === 'ACTIVO') {
                    return 'Responsable Inscripto';
                }
                if ($impuesto['idImpuesto'] == 32 && $impuesto['estado'] === 'ACTIVO') {
                    return 'Exento';
                }
            }
        }

        return 'Consumidor Final';
    }

    private function determinarCondicionIva($personaArray)
    {
        // Verificar si tiene monotributo activo
        if (isset($personaArray['datosMonotributo']['impuesto'])) {
            foreach ($personaArray['datosMonotributo']['impuesto'] as $impuesto) {
                if ($impuesto['idImpuesto'] == 20 && $impuesto['estadoImpuesto'] == 'AC') {
                    return 'Monotributo';
                }
            }
        }

        // Verificar régimen general
        if (isset($personaArray['datosRegimenGeneral']['impuesto'])) {
            foreach ($personaArray['datosRegimenGeneral']['impuesto'] as $impuesto) {
                if ($impuesto['idImpuesto'] == 30 && $impuesto['estadoImpuesto'] == 'AC') {
                    return 'Responsable Inscripto';
                }
                if ($impuesto['idImpuesto'] == 32 && $impuesto['estadoImpuesto'] == 'AC') {
                    return 'Exento';
                }
            }
        }

        // Si hay errores, determinar por defecto
        if (isset($personaArray['errorMonotributo']) && ! isset($personaArray['errorRegimenGeneral'])) {
            return 'Responsable Inscripto';
        }

        return 'Monotributo';
    }
}
