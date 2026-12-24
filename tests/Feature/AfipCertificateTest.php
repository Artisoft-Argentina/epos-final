<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\Afip\CertificateService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Carpeta propia: los tests nunca tocan los certificados reales.
    $this->storage = sys_get_temp_dir().'/epos-afip-'.uniqid();
    File::ensureDirectoryExists($this->storage.'/logs');
    $this->app->useStoragePath($this->storage);

    Http::preventStrayRequests();

    $this->seed([RoleSeeder::class, SettingsSeeder::class]);
    $this->actingAs(User::factory()->create()->assignRole('superadmin'));

    $this->payload = [
        'environment' => 'production',
        'business_name' => 'Ferretería Ñandú S.A.',
        'tax_id' => '30-71095505-7',
        'holder_tax_id' => '30-71095505-7',
        'alias' => 'epos',
    ];
});

afterEach(fn () => File::deleteDirectory($this->storage));

function afipPath(string $file): string
{
    return storage_path("app/private/afip/{$file}");
}

/** Firma un CSR como lo haría ARCA. */
function issueCertificate(string $csr, int $days = 730): string
{
    $caKey = openssl_pkey_new(['private_key_bits' => 2048]);
    $caCsr = openssl_csr_new(['commonName' => 'Computadores'], $caKey);
    $ca = openssl_csr_sign($caCsr, null, $caKey, 3650);

    openssl_x509_export(openssl_csr_sign($csr, $ca, $caKey, $days, ['digest_alg' => 'sha256']), $pem);

    return $pem;
}

function requestCertificate(array $overrides = []): string
{
    test()->post('/settings/afip/csr', [...test()->payload, ...$overrides])->assertSessionHasNoErrors();

    return File::get(afipPath('pending_request.csr'));
}

it('ARC-05 genera el pedido con el formato que exige ARCA', function () {
    $csr = requestCertificate();

    expect(openssl_csr_get_subject($csr))->toBe([
        'C' => 'AR',
        'O' => 'Ferretería Ñandú S.A.',
        'CN' => 'epos',
        'serialNumber' => 'CUIT 30710955057',
    ]);
    expect(openssl_pkey_get_details(openssl_csr_get_public_key($csr))['bits'])->toBe(2048);
});

it('ARC-05 entrega el pedido pero nunca la clave privada', function () {
    $csr = requestCertificate();

    $this->get('/settings/afip')->assertOk()
        ->assertDontSee('PRIVATE KEY')
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.csr', $csr)
            ->where('pending.alias', 'epos')
            ->where('certificate', null));

    $download = $this->get('/settings/afip/csr')->assertOk()->assertDownload('epos.csr');
    expect($download->streamedContent())->toBe($csr);
});

it('responde 404 si no hay pedido para descargar', function () {
    $this->get('/settings/afip/csr')->assertNotFound();
});

it('valida los datos del pedido', function (array $overrides, string $field) {
    $this->post('/settings/afip/csr', [...$this->payload, ...$overrides])->assertSessionHasErrors($field);

    expect(File::exists(afipPath('pending_key.pem')))->toBeFalse();
})->with([
    'CUIT con dígito verificador incorrecto' => [['tax_id' => '30710955058'], 'tax_id'],
    'CUIT vacío' => [['holder_tax_id' => ''], 'holder_tax_id'],
    'sociedad como titular en homologación' => [['environment' => 'homologacion'], 'holder_tax_id'],
    'alias con espacios' => [['alias' => 'mi alias'], 'alias'],
    'ambiente desconocido' => [['environment' => 'otro'], 'environment'],
    'razón social larga' => [['business_name' => str_repeat('a', 65)], 'business_name'],
]);

it('ARC-05 instala el certificado y recién ahí aplica CUIT y ambiente', function () {
    $certificate = issueCertificate(requestCertificate());

    expect(Setting::first()->afip_environment)->toBe('homologacion');

    File::put(afipPath('token_wsfe.json'), '{}');
    Cache::put('afip_auth_wsfe', ['token' => 'viejo']);

    $this->post('/settings/afip/certificate', ['certificate' => $certificate])->assertSessionHasNoErrors();

    expect(Setting::first())->tax_id->toBe('30710955057')->afip_environment->toBe('production');
    expect(openssl_x509_check_private_key(File::get(afipPath('cert.pem')), File::get(afipPath('key.pem'))))->toBeTrue();
    expect(File::exists(afipPath('token_wsfe.json')))->toBeFalse();
    expect(Cache::has('afip_auth_wsfe'))->toBeFalse();
    expect(File::exists(afipPath('pending_key.pem')))->toBeFalse();

    $this->get('/settings/afip')->assertInertia(fn (Assert $page) => $page
        ->where('pending', null)
        ->where('certificate.holder_tax_id', '30710955057')
        ->where('certificate.alias', 'epos'));
});

it('acepta el certificado como archivo, en PEM o en DER', function (bool $der) {
    $pem = issueCertificate(requestCertificate());
    $contents = $der ? base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem)) : $pem;

    $this->post('/settings/afip/certificate', [
        'certificate_file' => UploadedFile::fake()->createWithContent('epos.crt', $contents),
    ])->assertSessionHasNoErrors();

    expect(File::get(afipPath('cert.pem')))->toContain('BEGIN CERTIFICATE');
})->with(['PEM' => false, 'DER' => true]);

it('permite titular distinto de la empresa en homologación', function () {
    $csr = requestCertificate(['environment' => 'homologacion', 'holder_tax_id' => '20120940288']);

    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate($csr)])->assertSessionHasNoErrors();

    expect(Setting::first()->tax_id)->toBe('30710955057');
    expect(app(CertificateService::class)->current()['holder_tax_id'])->toBe('20120940288');
});

it('rechaza certificados que no sirven y conserva el pedido', function (string $case) {
    $csr = requestCertificate();

    $certificate = match ($case) {
        'texto cualquiera' => 'esto no es un certificado',
        'el propio pedido' => $csr,
        'de un pedido anterior' => issueCertificate($csr),
        'vencido' => issueCertificate($csr, 1),
    };

    if ($case === 'de un pedido anterior') {
        requestCertificate();
    }
    if ($case === 'vencido') {
        $this->travel(3)->days();
    }

    $this->post('/settings/afip/certificate', ['certificate' => $certificate])->assertSessionHasErrors('certificate');

    expect(File::exists(afipPath('cert.pem')))->toBeFalse();
    expect(File::exists(afipPath('pending_key.pem')))->toBeTrue();
})->with(['texto cualquiera', 'el propio pedido', 'de un pedido anterior', 'vencido']);

it('rechaza un certificado de otro CUIT', function () {
    requestCertificate();

    // Misma clave, pero emitido a nombre de otro titular.
    $key = openssl_pkey_get_private(File::get(afipPath('pending_key.pem')));
    openssl_csr_export(openssl_csr_new(['commonName' => 'epos', 'serialNumber' => 'CUIT 20120940288'], $key), $otherCsr);

    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate($otherCsr)])
        ->assertSessionHasErrors('certificate');

    expect(File::exists(afipPath('cert.pem')))->toBeFalse();
});

it('no instala nada si no hay pedido en curso', function () {
    $this->post('/settings/afip/certificate', ['certificate' => 'x'])->assertSessionHasErrors('certificate');
});

it('renueva sin tocar el certificado activo hasta instalar el nuevo', function () {
    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate(requestCertificate())]);
    $active = File::get(afipPath('cert.pem'));

    $csr = requestCertificate();
    expect(File::get(afipPath('cert.pem')))->toBe($active);

    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate($csr)])->assertSessionHasNoErrors();

    expect(File::get(afipPath('cert.pem')))->not->toBe($active);
    expect(File::get(afipPath('previous_cert.pem')))->toBe($active);
});

it('ARC-06 la carga manual exige que certificado y clave correspondan', function () {
    $certificate = issueCertificate(requestCertificate());
    $key = File::get(afipPath('pending_key.pem'));
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $otherKey);

    $upload = fn (string $keyContents) => $this->post('/settings/afip/upload', [
        'cert_file' => UploadedFile::fake()->createWithContent('cert.pem', $certificate),
        'key_file' => UploadedFile::fake()->createWithContent('key.pem', $keyContents),
    ]);

    $upload($otherKey)->assertSessionHasErrors('cert_file');
    expect(File::exists(afipPath('cert.pem')))->toBeFalse();

    $upload($key)->assertSessionHasNoErrors();
    expect(File::exists(afipPath('cert.pem')))->toBeTrue();
});

it('comparte los días hasta el vencimiento solo con quien administra ARCA', function () {
    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate(requestCertificate(), 20)]);

    $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page
        ->where('afipCertificateDaysLeft', fn ($days) => in_array($days, [19, 20], true)));

    $this->actingAs(User::factory()->create()->assignRole('cliente'))
        ->get('/settings/profile')
        ->assertInertia(fn (Assert $page) => $page->where('afipCertificateDaysLeft', null));
});

it('impide usar el asistente sin permiso', function () {
    $this->actingAs(User::factory()->create()->assignRole('vendedor'));

    $this->post('/settings/afip/csr', $this->payload)->assertForbidden();
    $this->get('/settings/afip/csr')->assertForbidden();
    $this->post('/settings/afip/certificate', ['certificate' => 'x'])->assertForbidden();
});

it('el estado distingue un certificado conectado de uno sin autorizar', function (bool $authorized) {
    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate(requestCertificate())]);

    $credentials = htmlspecialchars('<loginTicketResponse><credentials><token>tok</token><sign>sig</sign></credentials></loginTicketResponse>');
    $content = $authorized
        ? '<loginCmsResponse xmlns="http://wsaa.view.sua.dvadac.desein.afip.gov"><loginCmsReturn>'.$credentials.'</loginCmsReturn></loginCmsResponse>'
        : '<soapenv:Fault><faultcode>ns1:coe.notAuthorized</faultcode><faultstring>Computador no autorizado a acceder al servicio</faultstring></soapenv:Fault>';

    Http::fake([
        'wsaa.afip.gov.ar/*' => Http::response(
            '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body>'.$content.'</soapenv:Body></soapenv:Envelope>',
            $authorized ? 200 : 500
        ),
        'soa.afip.gob.ar/*' => Http::response('', 404),
    ]);

    $response = $this->getJson('/settings/afip/health')->assertOk()
        ->assertJsonPath('certificados.status', 'ok')
        ->assertJsonPath('certificados.details.subject', '30710955057')
        ->assertJsonPath('wsfe.status', $authorized ? 'ok' : 'error');

    expect($response->json('wsfe.message'))->toContain($authorized ? 'exitosa' : 'falta autorizarlo en ARCA');
})->with(['conectado' => true, 'sin autorizar' => false]);

it('el padrón usa el servicio vigente y acepta el anterior si es el autorizado', function (array $authorized, string $status) {
    $this->post('/settings/afip/certificate', ['certificate' => issueCertificate(requestCertificate())]);

    $credentials = htmlspecialchars('<loginTicketResponse><credentials><token>tok</token><sign>sig</sign></credentials></loginTicketResponse>');
    $envelope = fn (string $content) => Http::response('<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body>'.$content.'</soapenv:Body></soapenv:Envelope>');

    Http::fake([
        'wsaa.afip.gov.ar/*' => function ($request) use ($authorized, $credentials, $envelope) {
            preg_match('/in0>(.*?)</s', $request->body(), $cms);
            preg_match('/<service>(.*?)<\/service>/', base64_decode($cms[1]), $service);

            return $envelope(in_array($service[1], $authorized, true)
                ? '<loginCmsResponse xmlns="http://wsaa.view.sua.dvadac.desein.afip.gov"><loginCmsReturn>'.$credentials.'</loginCmsReturn></loginCmsResponse>'
                : '<soapenv:Fault><faultstring>Computador no autorizado a acceder al servicio</faultstring></soapenv:Fault>');
        },
        'soa.afip.gob.ar/*' => Http::response('', 404),
    ]);

    $response = $this->getJson('/settings/afip/health')->assertOk()
        ->assertJsonPath('padron.status', $status)
        ->assertJsonPath('wsfe.status', 'error')
        ->assertJsonPath('api_publica.status', 'warning');

    if ($status === 'error') {
        expect($response->json('padron.message'))->toContain('ws_sr_constancia_inscripcion');
    }
})->with([
    'vigente' => [['ws_sr_constancia_inscripcion'], 'ok'],
    'anterior' => [['ws_sr_padron_a5'], 'ok'],
    'ninguno' => [[], 'error'],
]);

it('verifica el CUIT', function (string $cuit, bool $valid) {
    expect(CertificateService::isValidCuit($cuit))->toBe($valid);
})->with([
    ['30710955057', true],
    ['20120940288', true],
    ['30710955058', false],
    ['3071095505', false],
    ['', false],
]);

it('ARC-09 subir certificados desde Empresa exige que correspondan entre sí y no pisa los vigentes', function () {
    $certificate = issueCertificate(requestCertificate());
    $key = File::get(afipPath('pending_key.pem'));
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $otherKey);

    $save = fn (array $files, array $data = []) => $this->post(route('empresa.store'), ['business_name' => 'Norte SA', ...$data, ...$files]);
    $files = fn (string $cert, string $keyContents) => [
        'cert_file' => UploadedFile::fake()->createWithContent('cert.pem', $cert),
        'key_file' => UploadedFile::fake()->createWithContent('key.pem', $keyContents),
    ];

    $save($files($certificate, $otherKey))->assertSessionHasErrors('cert_file');
    expect(File::exists(afipPath('cert.pem')))->toBeFalse()
        ->and(Setting::first()->business_name)->not->toBe('Norte SA');

    $save($files($certificate, $key))->assertSessionHasNoErrors();
    expect(File::exists(afipPath('cert.pem')))->toBeTrue()
        ->and(Setting::first()->business_name)->toBe('Norte SA');
});

it('ARC-09 subir certificados desde Empresa rechaza el vencido, el que no es certificado y el par incompleto', function () {
    $csr = requestCertificate();
    $key = File::get(afipPath('pending_key.pem'));
    $expired = issueCertificate($csr, 1);

    $save = fn (array $files) => $this->post(route('empresa.store'), ['business_name' => 'Norte SA', ...$files]);
    $upload = fn (string $name, string $contents) => UploadedFile::fake()->createWithContent($name, $contents);

    $save(['cert_file' => $upload('cert.pem', $csr), 'key_file' => $upload('key.pem', $key)])->assertSessionHasErrors('cert_file');
    $save(['cert_file' => $upload('cert.pem', issueCertificate($csr))])->assertSessionHasErrors('key_file');
    $save(['key_file' => $upload('key.pem', $key)])->assertSessionHasErrors('cert_file');

    $this->travel(3)->days();
    $save(['cert_file' => $upload('cert.pem', $expired), 'key_file' => $upload('key.pem', $key)])->assertSessionHasErrors('cert_file');

    expect(File::exists(afipPath('cert.pem')))->toBeFalse();
});

it('ADM-30 registra el pedido de certificado sin la clave ni el pedido', function () {
    $csr = requestCertificate();

    $log = Activity::query()->where('description', 'afip_request_generated')->first();
    $raw = json_encode(Activity::query()->get()->map->properties);

    expect($log)->not->toBeNull()
        ->and($log->log_name)->toBe('empresa')
        ->and($log->causer_id)->toBe(auth()->id())
        ->and($log->properties['environment'])->toBe('production')
        ->and($log->properties['alias'])->toBe('epos')
        ->and($raw)->not->toContain('PRIVATE KEY')->not->toContain('CERTIFICATE REQUEST')
        ->and($raw)->not->toContain(trim(explode("\n", $csr)[1]));
});

it('ADM-31 registra el certificado instalado con el asistente sin su contenido', function () {
    $certificate = issueCertificate(requestCertificate());

    $this->post('/settings/afip/certificate', ['certificate' => $certificate])->assertSessionHasNoErrors();

    $log = Activity::query()->where('description', 'afip_certificate_installed')->first();
    $raw = json_encode($log->properties);

    expect($log->causer_id)->toBe(auth()->id())
        ->and($log->properties['method'])->toBe('wizard')
        ->and($log->properties['alias'])->toBe('epos')
        ->and($log->properties)->toHaveKey('expires_at')
        ->and($raw)->not->toContain('PRIVATE KEY')->not->toContain('BEGIN CERTIFICATE');
});

it('ADM-31 registra el certificado cargado a mano sin certificado ni clave', function () {
    $certificate = issueCertificate(requestCertificate());
    $key = File::get(afipPath('pending_key.pem'));

    $this->post('/settings/afip/upload', [
        'cert_file' => UploadedFile::fake()->createWithContent('cert.pem', $certificate),
        'key_file' => UploadedFile::fake()->createWithContent('key.pem', $key),
    ])->assertSessionHasNoErrors();

    $log = Activity::query()->where('description', 'afip_certificate_installed')->first();
    $raw = json_encode($log->properties);

    expect($log->properties['method'])->toBe('manual')
        ->and($raw)->not->toContain('PRIVATE KEY')->not->toContain('BEGIN CERTIFICATE');
});

it('ADM-31 no registra nada si el certificado se rechaza', function () {
    requestCertificate();

    $this->post('/settings/afip/certificate', ['certificate' => 'x'])->assertSessionHasErrors('certificate');

    expect(Activity::query()->where('description', 'afip_certificate_installed')->exists())->toBeFalse();
});
