<?php

use App\Models\City;
use App\Models\Setting;
use App\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

const PADRON_URL = 'soa.afip.gob.ar/sr-padron/v2/persona/*';

beforeEach(function () {
    // Carpeta propia: los tests nunca tocan los certificados reales.
    $this->storage = sys_get_temp_dir().'/epos-arca-'.uniqid();
    File::ensureDirectoryExists($this->storage.'/logs');
    $this->app->useStoragePath($this->storage);

    Http::preventStrayRequests();
    $this->seedBusiness();
});

afterEach(fn () => File::deleteDirectory($this->storage));

/** Deja en la carpeta de ARCA un certificado y su clave que vencen en $days días. */
function installCertificate(int $days): void
{
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $csr = openssl_csr_new(['commonName' => 'epos'], $key);
    openssl_x509_export(openssl_csr_sign($csr, null, $key, $days), $cert);
    openssl_pkey_export($key, $privateKey);

    File::ensureDirectoryExists(storage_path('app/private/afip'));
    File::put(storage_path('app/private/afip/cert.pem'), $cert);
    File::put(storage_path('app/private/afip/key.pem'), $privateKey);
}

/** @return array<string, mixed> */
function padronResponse(): array
{
    return ['datosGenerales' => [
        'razonSocial' => 'FERRETERIA SUR SRL',
        'domicilioFiscal' => ['direccion' => 'AV COLON 123', 'localidad' => 'Córdoba', 'descripcionProvincia' => 'Córdoba', 'idProvincia' => 4, 'codPostal' => '5000'],
    ], 'datosRegimenGeneral' => ['impuesto' => [['idImpuesto' => 30, 'estado' => 'ACTIVO']]]];
}

it('ARC-07 avisa que faltan los certificados', function () {
    $this->signIn('admin');
    Http::fake([PADRON_URL => Http::response([], 500)]);

    $this->getJson(route('afip.health'))->assertOk()
        ->assertJsonPath('certificados.status', 'error')
        ->assertJsonPath('certificados.message', 'Faltan archivos de certificado')
        ->assertJsonPath('wsfe.status', 'warning')
        ->assertJsonPath('padron.status', 'warning');
});

it('ARC-07 marca conectado cada servicio con certificado válido y token', function () {
    $this->signIn('admin');
    installCertificate(365);
    Cache::put('afip_auth_wsfe', ['token' => 't', 'sign' => 's']);
    Cache::put('afip_auth_ws_sr_constancia_inscripcion', ['token' => 't', 'sign' => 's']);
    Http::fake([PADRON_URL => Http::response(padronResponse())]);

    $this->getJson(route('afip.health'))->assertOk()
        ->assertJsonPath('certificados.status', 'ok')
        ->assertJsonPath('certificados.details.days_left', fn (int $days) => in_array($days, [364, 365], true))
        ->assertJsonPath('wsfe.status', 'ok')
        ->assertJsonPath('padron.status', 'ok')
        ->assertJsonMissingPath('api_publica');
});

it('ARC-07 avisa que el certificado está por vencer', function () {
    $this->signIn('admin');
    installCertificate(10);
    Http::fake([PADRON_URL => Http::response([], 500)]);

    $this->getJson(route('afip.health'))->assertOk()
        ->assertJsonPath('certificados.status', 'warning')
        ->assertJsonPath('certificados.message', fn (string $message) => in_array($message, ['Certificado expira en 10 días', 'Certificado expira en 9 días'], true));
});

it('ARC-21 la configuración de ARCA muestra el CUIT de la empresa', function () {
    $this->signIn('admin');

    $this->get('/settings/afip')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('config.cuit', '30710955057')
        ->where('config.cuit_is_fallback', false));
});

it('ARC-21 sin CUIT en la empresa muestra el de respaldo y lo avisa', function () {
    $this->signIn('admin');
    Setting::first()->update(['tax_id' => null]);
    config(['afip.cuit' => '20111111112']);

    $this->get('/settings/afip')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('config.cuit', '20111111112')
        ->where('config.cuit_is_fallback', true));
});

it('ARC-07 el vendedor no ve el estado de los servicios', function () {
    $this->signIn('vendedor');

    $this->getJson(route('afip.health'))->assertForbidden();
});

/**
 * Respuesta SOAP del padrón de ARCA (personaServiceA5).
 *
 * @param  string  $general  Contenido de datosGenerales
 */
function padronSoap(string $general, string $rest = ''): string
{
    return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
        .'<ns2:getPersonaResponse xmlns:ns2="http://a5.soap.ws.server.puc.sr/"><personaReturn>'
        .'<datosGenerales>'.$general.'</datosGenerales>'.$rest
        .'</personaReturn></ns2:getPersonaResponse></soap:Body></soap:Envelope>';
}

function padronFault(string $message): string
{
    return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><soap:Fault>'
        .'<faultcode>soap:Server</faultcode><faultstring>'.$message.'</faultstring></soap:Fault></soap:Body></soap:Envelope>';
}

/** Deja listo el ingreso al padrón: ambiente y token vigente del servicio. */
function readyPadron(string $environment = 'homologacion'): void
{
    Setting::first()->update(['afip_environment' => $environment]);
    Cache::put('afip_auth_ws_sr_constancia_inscripcion', ['token' => 't', 'sign' => 's']);
}

it('ARC-08 completa los datos del cliente con lo que informa ARCA', function () {
    $this->signIn('vendedor');
    $cordoba = State::firstOrCreate(['name' => 'Córdoba']);
    $ciudad = City::firstOrCreate(['name' => 'Córdoba', 'state_id' => $cordoba->id]);
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response(padronSoap(
        '<razonSocial>FERRETERIA SUR SRL</razonSocial><domicilioFiscal><direccion>AV COLON 123</direccion><localidad>Córdoba</localidad>'
        .'<descripcionProvincia>Córdoba</descripcionProvincia><idProvincia>4</idProvincia><codPostal>5000</codPostal></domicilioFiscal>',
        '<datosRegimenGeneral><impuesto><idImpuesto>30</idImpuesto></impuesto></datosRegimenGeneral>'
    ))]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30-71095505-7'])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.business_name', 'FERRETERIA SUR SRL')
        ->assertJsonPath('data.address', 'AV COLON 123')
        ->assertJsonPath('data.zip_code', '5000')
        ->assertJsonPath('data.tax_status', 'Responsable Inscripto')
        ->assertJsonPath('data.state_id', $cordoba->id)
        ->assertJsonPath('data.city_id', $ciudad->id);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'personaServiceA5') && str_contains($request->body(), '<idPersona>30710955057</idPersona>'));
});

it('ARC-08 completa lo que haya cuando la persona no tiene domicilio fiscal', function () {
    $this->signIn('vendedor');
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response(padronSoap('<apellido>CARINE</apellido><nombre>LUCAS MANUEL</nombre>'))]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '20000000095'])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.business_name', 'CARINE, LUCAS MANUEL')
        ->assertJsonPath('data.address', '')
        ->assertJsonPath('data.state_id', null);
});

it('ARC-08 no consulta el servicio público de ARCA, que ya no existe', function () {
    $this->signIn('vendedor');
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response(padronSoap('<razonSocial>FERRETERIA SUR SRL</razonSocial>'))]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertOk();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'soa.afip.gob.ar'));
});

it('ARC-19 avisa que falta el certificado de la empresa', function () {
    $this->signIn('vendedor');

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'certificado'));
    Http::assertNothingSent();
});

it('ARC-19 avisa que el servicio de constancia no está autorizado en ARCA', function () {
    $this->signIn('vendedor');
    installCertificate(365);
    Http::fake(['wsaahomo.afip.gov.ar/*' => Http::response(
        '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><soapenv:Fault><faultstring>Computador no autorizado a acceder al servicio</faultstring></soapenv:Fault></soapenv:Body></soapenv:Envelope>',
        500
    )]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'Constancia de Inscripción'));
});

it('ARC-19 avisa que ARCA no encontró el número y aclara lo de homologación', function (string $environment, string $host, string $expected) {
    $this->signIn('vendedor');
    readyPadron($environment);
    Http::fake([$host => Http::response(padronFault('No existe persona con ese Id'), 500)]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'ARCA no encontró ese número') && str_contains($error, $expected));
})->with([
    'homologación' => ['homologacion', 'awshomo.afip.gov.ar/*', 'homologación'],
    'producción' => ['production', 'aws.afip.gov.ar/*', 'Revisá'],
]);

it('ARC-19 avisa cuando ARCA no responde o falla de otra forma', function (callable $fake, string $expected) {
    $this->signIn('vendedor');
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => $fake]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, $expected));
})->with([
    'sin conexión' => [fn () => throw new \Illuminate\Http\Client\ConnectionException('sin conexión'), 'No se pudo conectar con ARCA'],
    'otro error' => [fn () => Http::response(padronFault('Error interno'), 500), 'no pudo responder'],
]);

it('ARC-19 en homologación suma el detalle técnico de ARCA al aviso genérico', function () {
    $this->signIn('vendedor');
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response(padronFault('Error interno de prueba'), 500)]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'no pudo responder')
            && str_contains($error, 'Detalle: SOAP Fault: Error interno de prueba'));
});

it('ARC-19 en producción no muestra el detalle técnico de ARCA', function () {
    $this->signIn('vendedor');
    readyPadron('production');
    Http::fake(['aws.afip.gov.ar/*' => Http::response(padronFault('Error interno de prueba'), 500)]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'no pudo responder')
            && ! str_contains($error, 'Detalle') && ! str_contains($error, 'Error interno de prueba'));
});

it('ARC-20 deja vacía la razón social cuando ARCA no informa nombre', function (callable $body) {
    $this->signIn('vendedor');
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response($body())]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30000000007'])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.business_name', '');
})->with([
    'constancia con error' => [fn () => '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
        .'<getPersonaResponse><personaReturn><errorConstancia><error>sin datos</error></errorConstancia></personaReturn></getPersonaResponse>'
        .'</soap:Body></soap:Envelope>'],
    'datos generales sin nombre' => [fn () => padronSoap('<tipoPersona>JURIDICA</tipoPersona>')],
]);

it('ARC-20 conserva solo el apellido cuando falta el nombre', function () {
    $this->signIn('vendedor');
    readyPadron();
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response(padronSoap('<apellido>CARINE</apellido>'))]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '20000000095'])->assertOk()
        ->assertJsonPath('data.business_name', 'CARINE');
});

it('ARC-08 rechaza un número que no es CUIT ni DNI sin consultar a ARCA', function () {
    $this->signIn('vendedor');

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '123'])->assertUnprocessable()->assertJsonPath('success', false);
    $this->postJson(route('afip.consultar-cuit'), [])->assertUnprocessable();
    Http::assertNothingSent();
});

it('ARC-08 el cliente de la tienda no puede consultar el padrón', function () {
    $this->signIn('cliente');

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertForbidden();
    Http::assertNothingSent();
});
