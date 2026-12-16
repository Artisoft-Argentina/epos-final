<?php

namespace App\Services\Afip;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Genera, valida e instala el certificado con el que EPOS se identifica ante ARCA.
 *
 * El pedido en curso vive en archivos `pending_*`, separados del certificado
 * activo: se puede renovar sin interrumpir la facturación.
 */
class CertificateService
{
    private const SERVICES = ['wsfe', 'ws_sr_constancia_inscripcion', 'ws_sr_padron_a5'];

    /**
     * Genera la clave privada y el pedido de certificado (CSR). Reemplaza un pedido anterior sin completar.
     *
     * @param  array{environment: string, tax_id: string, holder_tax_id: string, business_name: string, alias: string}  $data
     */
    public function generateRequest(array $data): void
    {
        $configFile = tempnam(sys_get_temp_dir(), 'csr');

        // Config mínima: la del sistema agrega campos de relleno (ST=Some-State) al CSR.
        File::put($configFile, "[req]\ndistinguished_name=dn\n[dn]\n");

        try {
            $options = ['config' => $configFile, 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
            $key = openssl_pkey_new($options);
            $csr = $key ? openssl_csr_new([
                'countryName' => 'AR',
                'organizationName' => $data['business_name'],
                'commonName' => $data['alias'],
                'serialNumber' => "CUIT {$data['holder_tax_id']}",
            ], $key, $options) : false;

            if (! $csr || ! openssl_csr_export($csr, $csrPem) || ! openssl_pkey_export($key, $keyPem, null, $options)) {
                throw new RuntimeException('No se pudo generar el pedido de certificado.');
            }
        } finally {
            File::delete($configFile);
        }

        $this->write('pending_key.pem', $keyPem);
        $this->write('pending_request.csr', $csrPem);
        $this->write('pending.json', json_encode([...$data, 'created_at' => now()->toIso8601String()]));
    }

    /**
     * Pedido en curso, o null si no hay. Nunca incluye la clave privada.
     *
     * @return array{environment: string, tax_id: string, holder_tax_id: string, business_name: string, alias: string, created_at: string, csr: string}|null
     */
    public function pending(): ?array
    {
        foreach (['pending.json', 'pending_request.csr', 'pending_key.pem'] as $file) {
            if (! File::exists($this->path($file))) {
                return null;
            }
        }

        return [
            ...json_decode(File::get($this->path('pending.json')), true),
            'csr' => File::get($this->path('pending_request.csr')),
        ];
    }

    /**
     * Instala el certificado emitido por ARCA para el pedido en curso y aplica su CUIT y ambiente.
     */
    public function installCertificate(string $certificate): void
    {
        $pending = $this->pending();

        if (! $pending) {
            throw new RuntimeException('No hay un pedido de certificado en curso. Generá uno primero.');
        }

        $pem = $this->normalize($certificate);
        $key = File::get($this->path('pending_key.pem'));

        $this->ensureUsable($pem, $key);

        $holder = $this->details($pem)['holder_tax_id'];
        if ($holder !== $pending['holder_tax_id']) {
            throw new RuntimeException("El certificado pertenece al CUIT {$holder} y el pedido es del CUIT {$pending['holder_tax_id']}.");
        }

        $this->activate($pem, $key);

        Setting::firstOrFail()->update([
            'tax_id' => $pending['tax_id'],
            'afip_environment' => $pending['environment'],
        ]);

        File::delete([$this->path('pending.json'), $this->path('pending_request.csr'), $this->path('pending_key.pem')]);
    }

    /** Instala un certificado y una clave generados fuera de EPOS. */
    public function installPair(string $certificate, string $key): void
    {
        $pem = $this->normalize($certificate);

        $this->ensureUsable($pem, $key);
        $this->activate($pem, $key);
    }

    /**
     * Datos del certificado activo, o null si no hay o no se puede leer.
     *
     * @return array{alias: string, holder_tax_id: string, expires_at: string, days_left: int}|null
     */
    public function current(): ?array
    {
        $path = $this->path('cert.pem');

        return File::exists($path) ? $this->details(File::get($path)) : null;
    }

    /** Verifica los 11 dígitos y el dígito verificador. */
    public static function isValidCuit(string $cuit): bool
    {
        if (! preg_match('/^\d{11}$/', $cuit)) {
            return false;
        }

        $sum = 0;
        foreach ([5, 4, 3, 2, 7, 6, 5, 4, 3, 2] as $position => $weight) {
            $sum += (int) $cuit[$position] * $weight;
        }

        return (11 - $sum % 11) % 11 === (int) $cuit[10];
    }

    /** Acepta PEM o DER (binario) y devuelve PEM. */
    private function normalize(string $certificate): string
    {
        if (! str_contains($certificate, '-----BEGIN')) {
            $certificate = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($certificate), 64, "\n").'-----END CERTIFICATE-----';
        }

        $resource = @openssl_x509_read(trim($certificate));

        if (! $resource || ! openssl_x509_export($resource, $pem)) {
            throw new RuntimeException('El contenido no es un certificado válido. Revisá que sea el que descargaste de ARCA y no el pedido (CSR).');
        }

        return $pem;
    }

    private function ensureUsable(string $pem, string $key): void
    {
        if (! @openssl_x509_check_private_key($pem, $key)) {
            throw new RuntimeException('El certificado no corresponde a la clave privada. Si generaste más de un pedido, usá el certificado del último.');
        }

        if ($this->details($pem)['days_left'] < 0) {
            throw new RuntimeException('El certificado está vencido.');
        }
    }

    /** @return array{alias: string, holder_tax_id: string, expires_at: string, days_left: int}|null */
    private function details(string $pem): ?array
    {
        $info = @openssl_x509_parse($pem);

        if (! $info) {
            return null;
        }

        $expiresAt = Carbon::createFromTimestamp($info['validTo_time_t']);

        return [
            'alias' => $info['subject']['CN'] ?? '',
            'holder_tax_id' => preg_replace('/\D/', '', $info['subject']['serialNumber'] ?? ''),
            'expires_at' => $expiresAt->toIso8601String(),
            'days_left' => (int) floor(now()->diffInDays($expiresAt)),
        ];
    }

    private function activate(string $certificate, string $key): void
    {
        // Copia del par anterior, por si hay que volver atrás.
        foreach (['cert.pem', 'key.pem'] as $file) {
            if (File::exists($this->path($file))) {
                $this->write("previous_{$file}", File::get($this->path($file)));
            }
        }

        $this->write('key.pem', $key);
        $this->write('cert.pem', $certificate);

        // Los tokens se pidieron con el certificado anterior.
        File::delete(File::glob($this->path('token_*.json')));
        foreach (self::SERVICES as $service) {
            Cache::forget("afip_auth_{$service}");
        }
    }

    private function write(string $file, string $contents): void
    {
        File::ensureDirectoryExists($this->path(), 0700);

        $temporary = $this->path("{$file}.tmp");
        if (File::put($temporary, '') === false) {
            throw new RuntimeException('No se pudo escribir en la carpeta de certificados.');
        }

        // Permisos antes del contenido: la clave nunca queda legible por otros.
        File::chmod($temporary, 0600);
        File::put($temporary, $contents);
        File::move($temporary, $this->path($file));
    }

    private function path(string $file = ''): string
    {
        return storage_path('app/private/afip'.($file ? "/{$file}" : ''));
    }
}
