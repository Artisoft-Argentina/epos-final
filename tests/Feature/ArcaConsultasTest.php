<?php

use App\Models\City;
use App\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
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
        ->assertJsonPath('api_publica.status', 'ok');
});

it('ARC-07 avisa que el certificado está por vencer', function () {
    $this->signIn('admin');
    installCertificate(10);
    Http::fake([PADRON_URL => Http::response([], 500)]);

    $this->getJson(route('afip.health'))->assertOk()
        ->assertJsonPath('certificados.status', 'warning')
        ->assertJsonPath('certificados.message', fn (string $message) => in_array($message, ['Certificado expira en 10 días', 'Certificado expira en 9 días'], true));
});

it('ARC-07 no rompe cuando la API pública de ARCA no responde', function () {
    $this->signIn('admin');
    Http::fake([PADRON_URL => Http::response('', 503)]);

    $this->getJson(route('afip.health'))->assertOk()->assertJsonPath('api_publica.status', 'warning');
});

it('ARC-07 el vendedor no ve el estado de los servicios', function () {
    $this->signIn('vendedor');

    $this->getJson(route('afip.health'))->assertForbidden();
});

it('ARC-08 completa los datos del cliente con lo que informa ARCA', function () {
    $this->signIn('vendedor');
    $cordoba = State::firstOrCreate(['name' => 'Córdoba']);
    $ciudad = City::firstOrCreate(['name' => 'Córdoba', 'state_id' => $cordoba->id]);
    Http::fake([PADRON_URL => Http::response(padronResponse())]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30-71095505-7'])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.business_name', 'FERRETERIA SUR SRL')
        ->assertJsonPath('data.address', 'AV COLON 123')
        ->assertJsonPath('data.zip_code', '5000')
        ->assertJsonPath('data.tax_status', 'Responsable Inscripto')
        ->assertJsonPath('data.state_id', $cordoba->id)
        ->assertJsonPath('data.city_id', $ciudad->id);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/persona/30710955057'));
});

it('ARC-08 avisa cuando ARCA no encuentra el número y deja cargar a mano', function () {
    $this->signIn('vendedor');
    Http::fake([PADRON_URL => Http::response(['success' => false], 404)]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['error']);
});

it('ARC-08 avisa cuando ARCA no responde', function () {
    $this->signIn('vendedor');
    Http::fake([PADRON_URL => fn () => throw new \Illuminate\Http\Client\ConnectionException('sin conexión')]);

    $this->postJson(route('afip.consultar-cuit'), ['cuit' => '30710955057'])->assertUnprocessable()
        ->assertJsonPath('success', false);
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
