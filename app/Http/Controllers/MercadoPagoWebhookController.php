<?php

namespace App\Http\Controllers;

use App\Services\MercadoPagoPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MercadoPagoWebhookController extends Controller
{
    /**
     * Aviso de MercadoPago. Sin firma válida no consulta ni cambia nada. Con firma válida responde 200
     * aunque no haga nada, para que MercadoPago no reintente; si no puede consultar el pago devuelve 500
     * y el aviso se reintenta.
     */
    public function __invoke(Request $request, MercadoPagoPaymentService $payments): JsonResponse
    {
        $dataId = (string) $request->input('data.id', '');

        if (! $payments->hasValidSignature($request, $dataId)) {
            return response()->json(['message' => 'Firma inválida.'], 401);
        }

        if ($request->input('type') !== 'payment' || $dataId === '') {
            return response()->json(['status' => MercadoPagoPaymentService::IGNORED]);
        }

        try {
            $outcome = $payments->handlePayment($dataId);
        } catch (\Throwable $e) {
            Log::error('No se pudo procesar el aviso de MercadoPago', ['payment_id' => $dataId, 'message' => $e->getMessage()]);

            return response()->json(['message' => 'No se pudo consultar el pago.'], 500);
        }

        Log::info('Aviso de MercadoPago', ['payment_id' => $dataId, 'resultado' => $outcome]);

        return response()->json(['status' => $outcome]);
    }
}
