<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\ActivityRecorder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MercadoPagoController extends Controller
{
    public function index()
    {
        $empresa = Setting::first();

        return Inertia::render('settings/mercadopago', [
            'config' => [
                'public_key' => $empresa?->mp_public_key,
                'ambiente' => $empresa?->mp_environment ?? 'sandbox',
                'configured' => ! empty($empresa?->mp_access_token),
                'webhook_configured' => ! empty($empresa?->mp_webhook_secret),
                'webhook_url' => route('mercadopago.webhook'),
                // Nunca enviar el access_token completo al frontend
                'token_hint' => $empresa?->mp_access_token
                    ? substr($empresa->mp_access_token, 0, 8).'...'.substr($empresa->mp_access_token, -4)
                    : null,
            ],
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'access_token' => 'required|string|min:10',
            'public_key' => 'required|string|min:10',
            'ambiente' => 'required|in:sandbox,production',
            'webhook_secret' => 'nullable|string|min:10',
        ]);

        $empresa = Setting::firstOrFail();
        $empresa->update([
            'mp_access_token' => $request->access_token,
            'mp_public_key' => $request->public_key,
            'mp_environment' => $request->ambiente,
            ...($request->filled('webhook_secret') ? ['mp_webhook_secret' => $request->webhook_secret] : []),
        ]);

        ActivityRecorder::record('empresa', 'mercadopago_changed', null, [
            'label' => 'MercadoPago',
            'environment' => $request->ambiente,
            'webhook_secret_changed' => $request->filled('webhook_secret'),
        ]);

        return back()->with('success', 'Configuración de MercadoPago guardada correctamente');
    }
}
