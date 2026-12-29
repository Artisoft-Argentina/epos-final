<?php

namespace App\Services\Afip;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Servicio AFIP WebService
 * Implementación completa basada en documentación oficial
 */
class AfipWebService
{
    private string $cuit;

    private string $certPath;

    private string $keyPath;

    private bool $production;

    private const WSAA_URL_TEST = 'https://wsaahomo.afip.gov.ar/ws/services/LoginCms';

    private const WSAA_URL_PROD = 'https://wsaa.afip.gov.ar/ws/services/LoginCms';

    private const WSFE_URL_TEST = 'https://wswhomo.afip.gov.ar/wsfev1/service.asmx';

    private const WSFE_URL_PROD = 'https://servicios1.afip.gov.ar/wsfev1/service.asmx';

    private const WSR5_URL_TEST = 'https://awshomo.afip.gov.ar/sr-padron/webservices/personaServiceA5';

    private const WSR5_URL_PROD = 'https://aws.afip.gov.ar/sr-padron/webservices/personaServiceA5';

    public function __construct()
    {
        // Intentar obtener configuración desde InitialSetting (BD) o config
        $empresa = \App\Models\Setting::first();

        $rawCuit = $empresa?->tax_id ?: config('afip.cuit');
        $this->cuit = preg_replace('/\D/', '', (string) $rawCuit);

        $afipDir = $this->getAfipDir();
        $this->certPath = "{$afipDir}/cert.pem";
        $this->keyPath = "{$afipDir}/key.pem";

        $ambiente = $empresa?->afip_environment ?? config('afip.environment', 'homologacion');
        $this->production = $ambiente === 'production';

        // Invalidar token si cambió el CUIT o ambiente
        $this->validateTokenCuit();
    }

    private function getAfipDir(): string
    {
        return storage_path('app/private/afip');
    }

    private function validateTokenCuit(): void
    {
        $tokenFile = $this->getAfipDir().'/token_wsfe.json';

        if (file_exists($tokenFile)) {
            $tokenData = json_decode(file_get_contents($tokenFile), true);
            $savedCuit = $tokenData['cuit'] ?? null;
            $savedAmbiente = $tokenData['ambiente'] ?? null;
            $currentAmbiente = $this->production ? 'production' : 'homologacion';

            // Si cambió el CUIT o ambiente, invalidar token
            if ($savedCuit !== $this->cuit || $savedAmbiente !== $currentAmbiente) {
                Log::info('AFIP: Invalidando token por cambio de CUIT/ambiente', [
                    'saved_cuit' => $savedCuit,
                    'current_cuit' => $this->cuit,
                    'saved_ambiente' => $savedAmbiente,
                    'current_ambiente' => $currentAmbiente,
                ]);
                unlink($tokenFile);
                Cache::forget('afip_auth_wsfe');
            }
        }
    }

    private function getAuth(string $service): array
    {
        $cacheKey = "afip_auth_{$service}";
        $tokenFile = $this->getAfipDir()."/token_{$service}.json";

        // Intentar obtener del caché de Laravel
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        // Intentar obtener del archivo (backup persistente)
        if (file_exists($tokenFile)) {
            $tokenData = json_decode(file_get_contents($tokenFile), true);
            if ($tokenData && isset($tokenData['expires_at']) && $tokenData['expires_at'] > time()) {
                Cache::put($cacheKey, $tokenData['auth'], now()->addHours(11));

                return $tokenData['auth'];
            }
        }

        // Solicitar nuevo token
        $tra = $this->createTRA($service);
        $cms = $this->signTRA($tra);
        $response = $this->callWSAA($cms);
        $auth = $this->parseWSAAResponse($response);

        // Guardar en caché y archivo (incluir CUIT y ambiente para validación)
        Cache::put($cacheKey, $auth, now()->addHours(11));
        $dir = dirname($tokenFile);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($tokenFile, json_encode([
            'auth' => $auth,
            'cuit' => $this->cuit,
            'ambiente' => $this->production ? 'production' : 'homologacion',
            'expires_at' => time() + (11 * 3600), // 11 horas
            'created_at' => date('Y-m-d H:i:s'),
        ]));

        return $auth;
    }

    /**
     * ARCA reemplazó ws_sr_padron_a5 por ws_sr_constancia_inscripcion. Las empresas
     * que autorizaron el anterior siguen funcionando con ese.
     */
    private function getPadronAuth(): array
    {
        try {
            return $this->getAuth('ws_sr_constancia_inscripcion');
        } catch (\Exception $e) {
            if (! str_contains(mb_strtolower($e->getMessage()), 'no autorizado a acceder')) {
                throw $e;
            }
        }

        try {
            return $this->getAuth('ws_sr_padron_a5');
        } catch (\Exception) {
            throw $e;
        }
    }

    private function createTRA(string $service): string
    {
        $uniqueId = time();
        $generationTime = date('c', $uniqueId - 60);
        $expirationTime = date('c', $uniqueId + 60);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<loginTicketRequest version="1.0">
    <header>
        <uniqueId>{$uniqueId}</uniqueId>
        <generationTime>{$generationTime}</generationTime>
        <expirationTime>{$expirationTime}</expirationTime>
    </header>
    <service>{$service}</service>
</loginTicketRequest>
XML;
    }

    private function signTRA(string $tra): string
    {
        if (! file_exists($this->certPath) || ! file_exists($this->keyPath)) {
            Log::error('AFIP: Certificados no encontrados', [
                'cert' => $this->certPath,
                'key' => $this->keyPath,
                'cert_exists' => file_exists($this->certPath),
                'key_exists' => file_exists($this->keyPath),
            ]);
            throw new \Exception('Certificados AFIP no encontrados');
        }

        $traFile = sys_get_temp_dir().'/tra_'.time().'.xml';
        $cmsFile = sys_get_temp_dir().'/tra_'.time().'.cms';

        file_put_contents($traFile, $tra);

        $command = sprintf(
            'openssl smime -sign -in %s -out %s -signer %s -inkey %s -nodetach -outform DER 2>&1',
            escapeshellarg($traFile),
            escapeshellarg($cmsFile),
            escapeshellarg($this->certPath),
            escapeshellarg($this->keyPath)
        );

        exec($command, $output, $returnCode);

        if ($returnCode !== 0) {
            Log::error('AFIP: Error al firmar TRA', [
                'command' => $command,
                'output' => implode("\n", $output),
                'return_code' => $returnCode,
            ]);
            throw new \Exception('Error al firmar TRA: '.implode(', ', $output));
        }

        $cms = base64_encode(file_get_contents($cmsFile));

        unlink($traFile);
        unlink($cmsFile);

        return $cms;
    }

    private function callWSAA(string $cms): string
    {
        $url = $this->production ? self::WSAA_URL_PROD : self::WSAA_URL_TEST;

        $soap = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsaa="http://wsaa.view.sua.dvadac.desein.afip.gov">
    <soapenv:Header/>
    <soapenv:Body>
        <wsaa:loginCms>
            <wsaa:in0>{$cms}</wsaa:in0>
        </wsaa:loginCms>
    </soapenv:Body>
</soapenv:Envelope>
XML;

        return $this->postSoap($url, '', $soap);
    }

    private function parseWSAAResponse(string $response): array
    {
        $xml = simplexml_load_string($response);

        if ($xml === false) {
            throw new \Exception('Error parseando respuesta WSAA');
        }

        // Verificar si es un SOAP Fault
        $xml->registerXPathNamespace('soapenv', 'http://schemas.xmlsoap.org/soap/envelope/');
        $faults = $xml->xpath('//soapenv:Fault/faultstring');
        if (! empty($faults)) {
            $faultMsg = (string) $faults[0];

            // Si el error es que ya existe un token válido, informar al usuario
            if (str_contains($faultMsg, 'El CEE ya posee un TA valido')) {
                throw new \Exception('AFIP ya tiene un token activo. Espere unos minutos o ejecute: php artisan afip:clear-tokens');
            }

            throw new \Exception('WSAA Fault: '.$faultMsg);
        }

        $xml->registerXPathNamespace('ns', 'http://wsaa.view.sua.dvadac.desein.afip.gov');
        $loginCmsReturn = $xml->xpath('//ns:loginCmsReturn');

        if (empty($loginCmsReturn)) {
            Log::error('WSAA: No se encontró loginCmsReturn', ['response' => $response]);
            throw new \Exception('No se encontró loginCmsReturn en respuesta WSAA');
        }

        $credentials = simplexml_load_string((string) $loginCmsReturn[0]);

        return [
            'token' => (string) $credentials->credentials->token,
            'sign' => (string) $credentials->credentials->sign,
        ];
    }

    public function consultarPadron(string $cuit): array
    {
        try {
            $auth = $this->getPadronAuth();
            $url = $this->production ? self::WSR5_URL_PROD : self::WSR5_URL_TEST;

            $soap = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:a5="http://a5.soap.ws.server.puc.sr/">
    <soapenv:Header/>
    <soapenv:Body>
        <a5:getPersona>
            <token>{$auth['token']}</token>
            <sign>{$auth['sign']}</sign>
            <cuitRepresentada>{$this->cuit}</cuitRepresentada>
            <idPersona>{$cuit}</idPersona>
        </a5:getPersona>
    </soapenv:Body>
</soapenv:Envelope>
XML;

            $response = $this->postSoap($url, '', $soap);

            return $this->parsePadronResponse($response);
        } catch (\Exception $e) {
            throw $e;
        }
    }

    /** "Apellido, Nombre", sin la coma suelta cuando falta alguno de los dos. */
    private function fullName(string $lastName, string $firstName): string
    {
        return implode(', ', array_filter([trim($lastName), trim($firstName)], fn (string $part): bool => $part !== ''));
    }

    private function parsePadronResponse(string $response): array
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);

        if (! $dom->loadXML($response)) {
            throw new \Exception('No se pudo parsear XML');
        }

        libxml_clear_errors();

        // Verificar SOAP Fault
        $faults = $dom->getElementsByTagName('Fault');
        if ($faults->length > 0) {
            $faultString = $faults->item(0)->getElementsByTagName('faultstring')->item(0)->nodeValue;
            throw new \Exception('SOAP Fault: '.$faultString);
        }

        // Buscar personaReturn (sin namespace)
        $personaReturn = $dom->getElementsByTagName('personaReturn');

        if ($personaReturn->length === 0) {
            throw new \Exception('No se encontró personaReturn');
        }

        $persona = $personaReturn->item(0);

        // Buscar errorConstancia
        $errorConstancia = $persona->getElementsByTagName('errorConstancia');
        if ($errorConstancia->length > 0) {
            $error = $errorConstancia->item(0);
            $apellido = $error->getElementsByTagName('apellido')->item(0)->nodeValue ?? '';
            $nombre = $error->getElementsByTagName('nombre')->item(0)->nodeValue ?? '';

            return [
                'razonsocial' => $this->fullName($apellido, $nombre),
                'direccion' => '',
                'localidad' => '',
                'provincia' => '',
                'provincia_id_afip' => 0,
                'codigopostal' => '',
                'condicioniva' => 'Consumidor Final',
            ];
        }

        // Buscar datosGenerales
        $datosGenerales = $persona->getElementsByTagName('datosGenerales');
        if ($datosGenerales->length === 0) {
            throw new \Exception('No se encontraron datosGenerales');
        }

        $dg = $datosGenerales->item(0);

        $razonSocial = $dg->getElementsByTagName('razonSocial')->item(0)->nodeValue ?? '';
        if (empty($razonSocial)) {
            $apellido = $dg->getElementsByTagName('apellido')->item(0)->nodeValue ?? '';
            $nombre = $dg->getElementsByTagName('nombre')->item(0)->nodeValue ?? '';
            $razonSocial = $this->fullName($apellido, $nombre);
        }

        $domicilio = $dg->getElementsByTagName('domicilioFiscal')->item(0);
        $direccion = $domicilio?->getElementsByTagName('direccion')->item(0)->nodeValue ?? '';
        $localidad = $domicilio?->getElementsByTagName('localidad')->item(0)->nodeValue ?? '';
        $provincia = $domicilio?->getElementsByTagName('descripcionProvincia')->item(0)->nodeValue ?? '';
        $idProvincia = $domicilio?->getElementsByTagName('idProvincia')->item(0)->nodeValue ?? 0;
        $codPostal = $domicilio?->getElementsByTagName('codPostal')->item(0)->nodeValue ?? '';

        $condicionIva = $this->determinarCondicionIvaDOM($persona);

        return [
            'razonsocial' => $razonSocial,
            'direccion' => $direccion,
            'localidad' => $localidad,
            'provincia' => $provincia,
            'provincia_id_afip' => (int) $idProvincia,
            'codigopostal' => $codPostal,
            'condicioniva' => $condicionIva,
        ];
    }

    private function determinarCondicionIvaDOM($persona): string
    {
        try {
            if ($persona->getElementsByTagName('datosMonotributo')->length > 0) {
                return 'Monotributo';
            }

            $datosRG = $persona->getElementsByTagName('datosRegimenGeneral');
            if ($datosRG->length > 0) {
                $impuestos = $datosRG->item(0)->getElementsByTagName('impuesto');
                foreach ($impuestos as $impuesto) {
                    $idImpuesto = $impuesto->getElementsByTagName('idImpuesto')->item(0)->nodeValue ?? '';
                    if ($idImpuesto == '30') {
                        return 'Responsable Inscripto';
                    }
                    if ($idImpuesto == '32') {
                        return 'Exento';
                    }
                }
            }

            return 'Consumidor Final';
        } catch (\Exception $e) {
            return 'Consumidor Final';
        }
    }

    private function determinarCondicionIva($persona): string
    {
        try {
            if (isset($persona->datosMonotributo)) {
                return 'Monotributo';
            }

            if (isset($persona->datosRegimenGeneral->impuesto)) {
                foreach ($persona->datosRegimenGeneral->impuesto as $impuesto) {
                    if ((int) $impuesto->idImpuesto === 30) {
                        return 'Responsable Inscripto';
                    }
                    if ((int) $impuesto->idImpuesto === 32) {
                        return 'Exento';
                    }
                }
            }

            return 'Consumidor Final';
        } catch (\Exception $e) {
            Log::warning('AfipWebService: Error determinando condición IVA', ['error' => $e->getMessage()]);

            return 'Consumidor Final';
        }
    }

    /** Último número autorizado para el punto de venta y tipo de comprobante. */
    public function ultimoComprobante(int $ptoVta, int $cbteTipo): int
    {
        $result = $this->callWsfe('FECompUltimoAutorizado', <<<XML
            <ar:PtoVta>{$ptoVta}</ar:PtoVta>
            <ar:CbteTipo>{$cbteTipo}</ar:CbteTipo>
XML);

        $this->throwIfErrors($result);

        $number = $this->nodeText($result, 'CbteNro');
        if ($number === '') {
            throw new \Exception('ARCA no informó el último comprobante autorizado.');
        }

        return (int) $number;
    }

    /**
     * Datos de un comprobante ya autorizado, o null si no existe.
     *
     * @return array{cae: string, vencimiento_cae: string, numero: int, total: float, doc_nro: int}|null
     */
    public function consultarComprobante(int $ptoVta, int $cbteTipo, int $numero): ?array
    {
        $result = $this->callWsfe('FECompConsultar', <<<XML
            <ar:FeCompConsReq>
                <ar:CbteTipo>{$cbteTipo}</ar:CbteTipo>
                <ar:CbteNro>{$numero}</ar:CbteNro>
                <ar:PtoVta>{$ptoVta}</ar:PtoVta>
            </ar:FeCompConsReq>
XML);

        // 602: el comprobante no existe en ARCA.
        $error = $result->getElementsByTagName('Err')->item(0);
        if ($error && $this->nodeText($error, 'Code') === '602') {
            return null;
        }
        $this->throwIfErrors($result);

        $cae = $this->nodeText($result, 'CodAutorizacion');
        if ($cae === '') {
            throw new \Exception('ARCA no informó el CAE del comprobante consultado.');
        }

        return [
            'cae' => $cae,
            'vencimiento_cae' => $this->nodeText($result, 'FchVto'),
            'numero' => $numero,
            'total' => (float) $this->nodeText($result, 'ImpTotal'),
            'doc_nro' => (int) $this->nodeText($result, 'DocNro'),
        ];
    }

    /**
     * Pide el CAE de un comprobante.
     *
     * @param  array<string, mixed>  $datos
     * @return array{cae: string, vencimiento_cae: string, numero: int}
     *
     * @throws AfipConnectionException Si no se sabe si ARCA llegó a emitirlo.
     */
    public function solicitarCae(array $datos, int $numero): array
    {
        $alicuotas = '';
        foreach ($datos['Iva'] as $alicuota) {
            $alicuotas .= "<ar:AlicIva><ar:Id>{$alicuota['Id']}</ar:Id>"
                ."<ar:BaseImp>{$this->amount($alicuota['BaseImp'])}</ar:BaseImp>"
                ."<ar:Importe>{$this->amount($alicuota['Importe'])}</ar:Importe></ar:AlicIva>";
        }

        $asociados = '';
        foreach ($datos['CbtesAsoc'] ?? [] as $asociado) {
            $cuit = $asociado['Cuit'] !== '' ? "<ar:Cuit>{$asociado['Cuit']}</ar:Cuit>" : '';
            $asociados .= "<ar:CbteAsoc><ar:Tipo>{$asociado['Tipo']}</ar:Tipo><ar:PtoVta>{$asociado['PtoVta']}</ar:PtoVta>"
                ."<ar:Nro>{$asociado['Nro']}</ar:Nro>{$cuit}<ar:CbteFch>{$asociado['CbteFch']}</ar:CbteFch></ar:CbteAsoc>";
        }
        $asociados = $asociados === '' ? '' : "<ar:CbtesAsoc>{$asociados}</ar:CbtesAsoc>";

        // ARCA rechaza el nodo Iva en los comprobantes C, incluso vacío.
        $iva = $alicuotas === '' ? '' : "<ar:Iva>{$alicuotas}</ar:Iva>";

        $result = $this->callWsfe('FECAESolicitar', <<<XML
            <ar:FeCAEReq>
                <ar:FeCabReq>
                    <ar:CantReg>1</ar:CantReg>
                    <ar:PtoVta>{$datos['PtoVta']}</ar:PtoVta>
                    <ar:CbteTipo>{$datos['CbteTipo']}</ar:CbteTipo>
                </ar:FeCabReq>
                <ar:FeDetReq>
                    <ar:FECAEDetRequest>
                        <ar:Concepto>{$datos['Concepto']}</ar:Concepto>
                        <ar:DocTipo>{$datos['DocTipo']}</ar:DocTipo>
                        <ar:DocNro>{$datos['DocNro']}</ar:DocNro>
                        <ar:CbteDesde>{$numero}</ar:CbteDesde>
                        <ar:CbteHasta>{$numero}</ar:CbteHasta>
                        <ar:CbteFch>{$datos['CbteFch']}</ar:CbteFch>
                        <ar:ImpTotal>{$this->amount($datos['ImpTotal'])}</ar:ImpTotal>
                        <ar:ImpTotConc>{$this->amount($datos['ImpTotConc'])}</ar:ImpTotConc>
                        <ar:ImpNeto>{$this->amount($datos['ImpNeto'])}</ar:ImpNeto>
                        <ar:ImpOpEx>{$this->amount($datos['ImpOpEx'])}</ar:ImpOpEx>
                        <ar:ImpTrib>{$this->amount($datos['ImpTrib'])}</ar:ImpTrib>
                        <ar:ImpIVA>{$this->amount($datos['ImpIVA'])}</ar:ImpIVA>
                        <ar:MonId>{$datos['MonId']}</ar:MonId>
                        <ar:MonCotiz>{$datos['MonCotiz']}</ar:MonCotiz>
                        <ar:CondicionIVAReceptorId>{$datos['CondicionIVAReceptor']}</ar:CondicionIVAReceptorId>
                        {$asociados}
                        {$iva}
                    </ar:FECAEDetRequest>
                </ar:FeDetReq>
            </ar:FeCAEReq>
XML);

        $detail = $result->getElementsByTagName('FECAEDetResponse')->item(0);

        if ($detail && $this->nodeText($detail, 'Resultado') === 'A') {
            return [
                'cae' => $this->nodeText($detail, 'CAE'),
                'vencimiento_cae' => $this->nodeText($detail, 'CAEFchVto'),
                'numero' => (int) $this->nodeText($detail, 'CbteDesde'),
            ];
        }

        $codes = $this->errorCodes($result);
        $internalError = array_filter($codes, fn (int $code) => $code >= 500 && $code < 600);
        $rejected = $codes || $this->nodeText($result, 'Resultado') === 'R';

        // Un error interno de ARCA (500 a 502) o una respuesta incompleta no prueban que se haya rechazado.
        if ($internalError || ! $rejected) {
            Log::error('AFIP: Autorización sin resultado', ['errors' => $this->messages($result, 'Err')]);
            throw new AfipConnectionException('ARCA tuvo un error interno. Probá de nuevo en unos minutos.');
        }

        $this->throwIfErrors($result);

        $reasons = $detail ? $this->messages($detail, 'Obs') : '';
        throw new \Exception('ARCA rechazó la factura: '.($reasons ?: 'sin detalle.'));
    }

    /** Llama a un método de facturación y devuelve el nodo con su resultado. */
    private function callWsfe(string $method, string $body): \DOMElement
    {
        $auth = $this->getAuth('wsfe');

        $response = $this->postSoap(
            $this->production ? self::WSFE_URL_PROD : self::WSFE_URL_TEST,
            "http://ar.gov.afip.dif.FEV1/{$method}",
            <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ar="http://ar.gov.afip.dif.FEV1/">
    <soapenv:Header/>
    <soapenv:Body>
        <ar:{$method}>
            <ar:Auth>
                <ar:Token>{$auth['token']}</ar:Token>
                <ar:Sign>{$auth['sign']}</ar:Sign>
                <ar:Cuit>{$this->cuit}</ar:Cuit>
            </ar:Auth>
{$body}
        </ar:{$method}>
    </soapenv:Body>
</soapenv:Envelope>
XML
        );

        $dom = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $response !== '' && $dom->loadXML($response);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $result = $loaded ? $dom->getElementsByTagName("{$method}Result")->item(0) : null;
        if ($result) {
            return $result;
        }

        Log::error("AFIP: Respuesta inesperada de {$method}", ['response' => mb_substr($response, 0, 2000)]);
        throw new AfipConnectionException('ARCA no está respondiendo correctamente. Probá de nuevo en unos minutos.');
    }

    /** @throws AfipConnectionException */
    private function postSoap(string $url, string $action, string $soap): string
    {
        try {
            return Http::timeout(30)->connectTimeout(10)
                // El DHE que ofrece ARCA en producción es débil y OpenSSL 3 lo rechaza: se usa ECDHE.
                ->withOptions(['curl' => [CURLOPT_SSL_CIPHER_LIST => 'DEFAULT:!DHE']])
                ->withHeaders(['SOAPAction' => "\"{$action}\""])
                ->withBody($soap, 'text/xml; charset=utf-8')
                ->post($url)
                ->body();
        } catch (ConnectionException $e) {
            Log::error('AFIP: Sin conexión', ['url' => $url, 'error' => $e->getMessage()]);
            throw new AfipConnectionException('No se pudo conectar con ARCA. Probá de nuevo en unos minutos.');
        }
    }

    private function throwIfErrors(\DOMElement $result): void
    {
        if ($errors = $this->messages($result, 'Err')) {
            throw new \Exception("ARCA respondió: {$errors}");
        }
    }

    /** @return list<int> */
    private function errorCodes(\DOMElement $result): array
    {
        $codes = [];
        foreach ($result->getElementsByTagName('Err') as $error) {
            $codes[] = (int) $this->nodeText($error, 'Code');
        }

        return $codes;
    }

    private function messages(\DOMElement $node, string $tag): string
    {
        $messages = [];
        foreach ($node->getElementsByTagName($tag) as $item) {
            $messages[] = "[{$this->nodeText($item, 'Code')}] {$this->nodeText($item, 'Msg')}";
        }

        return implode('; ', $messages);
    }

    private function nodeText(\DOMElement $node, string $tag): string
    {
        return trim($node->getElementsByTagName($tag)->item(0)?->textContent ?? '');
    }

    private function amount(float|int $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
