<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\GenerateAfipCsrRequest;
use App\Http\Requests\Settings\InstallAfipCertificateRequest;
use App\Models\Setting;
use App\Services\ActivityRecorder;
use App\Services\Afip\AfipWebService;
use App\Services\Afip\CertificateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AfipController extends Controller
{
    public function __construct(private readonly CertificateService $certificates) {}

    private function afipDir(): string
    {
        return storage_path('app/private/afip');
    }

    public function index()
    {
        $empresa = Setting::first();
        $afipDir = $this->afipDir();

        return Inertia::render('settings/afip', [
            'config' => [
                'cuit' => $empresa?->tax_id,
                'ambiente' => $empresa?->afip_environment ?? 'homologacion',
                'punto_venta' => $empresa?->pos_number ?? 1,
                'cert_exists' => file_exists("{$afipDir}/cert.pem"),
                'key_exists' => file_exists("{$afipDir}/key.pem"),
            ],
            'company' => [
                'business_name' => $empresa?->business_name,
                'tax_id' => $empresa?->tax_id,
            ],
            'certificate' => $this->certificates->current(),
            'pending' => $this->certificates->pending(),
        ]);
    }

    public function healthCheck()
    {
        $results = [
            'api_publica' => $this->checkApiPublica(),
            'wsfe' => $this->checkWsfe(),
            'padron' => $this->checkPadron(),
            'certificados' => $this->checkCertificados(),
        ];

        return response()->json($results);
    }

    private function checkApiPublica(): array
    {
        try {
            $response = Http::timeout(10)->connectTimeout(5)
                ->get('https://soa.afip.gob.ar/sr-padron/v2/persona/33693450239');

            if ($response->ok() && $response->json('datosGenerales')) {
                return ['status' => 'ok', 'message' => 'API pública funcionando correctamente'];
            }

        } catch (\Exception) {
            // ARCA no garantiza este servicio: su caída no impide facturar.
        }

        return ['status' => 'warning', 'message' => 'ARCA no lo tiene disponible. No hace falta para facturar ni depende de tu certificado.'];
    }

    private function checkWsfe(): array
    {
        return $this->checkService('wsfe', 'Autenticación WSFE exitosa');
    }

    private function checkPadron(): array
    {
        return $this->checkService('ws_sr_constancia_inscripcion', 'Autenticación Padrón exitosa', 'getPadronAuth');
    }

    private function checkService(string $service, string $successMessage, string $authMethod = 'getAuth'): array
    {
        $afipDir = $this->afipDir();

        if (! file_exists("{$afipDir}/cert.pem") || ! file_exists("{$afipDir}/key.pem")) {
            return ['status' => 'warning', 'message' => 'Certificados no configurados'];
        }

        try {
            $getAuth = new \ReflectionMethod(AfipWebService::class, $authMethod);
            $auth = $getAuth->invoke(new AfipWebService, $service);

            if (! empty($auth['token']) && ! empty($auth['sign'])) {
                return ['status' => 'ok', 'message' => $successMessage];
            }

            return ['status' => 'error', 'message' => 'No se pudo obtener token de autenticación'];
        } catch (\Exception $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'no le permite actuar')) {
                $message = 'CUIT configurado no coincide con certificados';
            } elseif (str_contains(mb_strtolower($message), 'no autorizado a acceder')) {
                $message = "El certificado es válido, pero falta autorizarlo en ARCA para usar el servicio «{$service}». Seguí el paso 4 del asistente.";
            }

            return ['status' => 'error', 'message' => $message];
        }
    }

    private function checkCertificados(): array
    {
        $afipDir = $this->afipDir();
        $certPath = "{$afipDir}/cert.pem";
        $keyPath = "{$afipDir}/key.pem";

        $certExists = file_exists($certPath);
        $keyExists = file_exists($keyPath);

        if (! $certExists || ! $keyExists) {
            return [
                'status' => 'error',
                'message' => 'Faltan archivos de certificado',
                'details' => [
                    'cert' => $certExists ? 'OK' : 'No encontrado',
                    'key' => $keyExists ? 'OK' : 'No encontrado',
                ],
            ];
        }

        try {
            $certContent = file_get_contents($certPath);
            $certInfo = openssl_x509_parse($certContent);

            if (! $certInfo) {
                return ['status' => 'error', 'message' => 'Certificado inválido o corrupto'];
            }

            $validTo = $certInfo['validTo_time_t'];
            $daysLeft = floor(($validTo - time()) / 86400);

            if ($daysLeft < 0) {
                return ['status' => 'error', 'message' => 'Certificado expirado hace '.abs($daysLeft).' días'];
            }

            if ($daysLeft < 30) {
                return [
                    'status' => 'warning',
                    'message' => "Certificado expira en {$daysLeft} días",
                    'details' => [
                        'subject' => preg_replace('/\D/', '', $certInfo['subject']['serialNumber'] ?? '') ?: 'N/A',
                        'expires' => date('d/m/Y', $validTo),
                    ],
                ];
            }

            return [
                'status' => 'ok',
                'message' => 'Certificados válidos',
                'details' => [
                    'subject' => preg_replace('/\D/', '', $certInfo['subject']['serialNumber'] ?? '') ?: 'N/A',
                    'expires' => date('d/m/Y', $validTo),
                    'days_left' => $daysLeft,
                ],
            ];

        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'Error verificando certificado: '.$e->getMessage()];
        }
    }

    public function generateCsr(GenerateAfipCsrRequest $request): RedirectResponse
    {
        $this->reportingErrorsOn('environment', fn () => $this->certificates->generateRequest(
            Arr::only($request->validated(), ['environment', 'tax_id', 'holder_tax_id', 'business_name', 'alias'])
        ));

        ActivityRecorder::record('empresa', 'afip_request_generated', null, [
            'label' => 'Certificado de ARCA',
            'environment' => $request->validated('environment'),
            'alias' => $request->validated('alias'),
        ]);

        return back()->with('success', 'Pedido de certificado generado');
    }

    public function downloadCsr(): StreamedResponse
    {
        $pending = $this->certificates->pending();

        abort_unless((bool) $pending, 404);

        return response()->streamDownload(
            fn () => print ($pending['csr']),
            "{$pending['alias']}.csr",
            ['Content-Type' => 'application/pkcs10']
        );
    }

    public function installCertificate(InstallAfipCertificateRequest $request): RedirectResponse
    {
        $this->reportingErrorsOn('certificate', fn () => $this->certificates->installCertificate($request->certificate()));

        $this->recordInstalled('wizard');

        return back()->with('success', 'Certificado instalado correctamente');
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'cert_file' => 'required|file|max:64',
            'key_file' => 'required|file|max:64',
        ]);

        $this->reportingErrorsOn('cert_file', fn () => $this->certificates->installPair(
            $request->file('cert_file')->get(),
            $request->file('key_file')->get()
        ));

        $this->recordInstalled('manual');

        return back()->with('success', 'Certificados subidos correctamente');
    }

    /** Deja constancia de la instalación: nunca el certificado ni la clave, solo sus datos públicos. */
    private function recordInstalled(string $method): void
    {
        $certificate = $this->certificates->current();

        ActivityRecorder::record('empresa', 'afip_certificate_installed', null, [
            'label' => 'Certificado de ARCA',
            'method' => $method,
            'alias' => $certificate['alias'] ?? null,
            'expires_at' => $certificate['expires_at'] ?? null,
        ]);
    }

    /** Muestra como error del campo lo que rechaza el servicio de certificados. */
    private function reportingErrorsOn(string $field, callable $action): void
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
