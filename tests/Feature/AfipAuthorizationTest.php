<?php

use App\Enums\PaymentStatus;
use App\Enums\SaleCondition;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\Functions\AuthorizeInvoiceFunction;
use App\Services\SaleService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->storage = sys_get_temp_dir().'/epos-afip-'.uniqid();
    File::ensureDirectoryExists($this->storage.'/logs');
    $this->app->useStoragePath($this->storage);

    $this->seed([RoleSeeder::class, SettingsSeeder::class]);
    Setting::first()->update(['tax_id' => '30710955057', 'tax_status' => 'Responsable Inscripto', 'afip_environment' => 'homologacion']);
    $this->admin = User::factory()->create()->assignRole('superadmin');
    $this->actingAs($this->admin);

    // Credencial de ARCA ya obtenida: estos tests cubren la factura, no el login.
    Cache::put('afip_auth_wsfe', ['token' => 'TOKEN', 'sign' => 'SIGN']);

    fakeArca();
});

afterEach(fn () => File::deleteDirectory($this->storage));

/**
 * ARCA simulado: numera, recuerda lo emitido y responde con el formato oficial.
 * `$onRequest`: null autoriza, 'reject' rechaza, 'lost' emite y corta la
 * conexión, 'down' corta la conexión sin emitir, '500' y 'empty' emiten y
 * responden un error interno o nada.
 */
function fakeArca(): void
{
    test()->arca = (object) ['issued' => [], 'sent' => [], 'onRequest' => null];
    $arca = test()->arca;

    Http::preventStrayRequests();
    Http::fake(['wswhomo.afip.gov.ar/*' => function (Request $request) use ($arca) {
        $body = preg_replace('/(<\/?)ar:/', '$1', $request->body());
        $field = fn (string $tag) => preg_match("/<{$tag}>(.*?)<\/{$tag}>/s", $body, $m) ? $m[1] : null;
        $method = trim(substr($request->header('SOAPAction')[0], strlen('"http://ar.gov.afip.dif.FEV1/')), '"');
        $reply = fn (string $xml) => Http::response('<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            ."<{$method}Response xmlns=\"http://ar.gov.afip.dif.FEV1/\"><{$method}Result>{$xml}</{$method}Result></{$method}Response></soap:Body></soap:Envelope>");
        $key = fn ($number) => "{$field('CbteTipo')}-{$field('PtoVta')}-{$number}";

        if ($method === 'FECompUltimoAutorizado') {
            $prefix = $key('');

            return $reply('<CbteNro>'.count(array_filter(array_keys($arca->issued), fn ($k) => str_starts_with($k, $prefix))).'</CbteNro>');
        }

        if ($method === 'FECompConsultar') {
            $found = $arca->issued[$key($field('CbteNro'))] ?? null;

            return $reply($found
                ? "<ResultGet><DocNro>{$found['DocNro']}</DocNro><ImpTotal>{$found['ImpTotal']}</ImpTotal><Resultado>A</Resultado><CodAutorizacion>{$found['cae']}</CodAutorizacion><FchVto>20261225</FchVto></ResultGet>"
                : '<Errors><Err><Code>602</Code><Msg>No existen datos en nuestros registros</Msg></Err></Errors>');
        }

        $sent = ['body' => $body];
        foreach (['PtoVta', 'CbteTipo', 'DocTipo', 'DocNro', 'CbteDesde', 'ImpTotal', 'ImpNeto', 'ImpIVA', 'CondicionIVAReceptorId'] as $tag) {
            $sent[$tag] = $field($tag);
        }
        $arca->sent[] = $sent;

        if ($arca->onRequest === 'reject') {
            return $reply('<FeCabResp><Resultado>R</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><Resultado>R</Resultado><Observaciones><Obs><Code>10016</Code><Msg>Fecha fuera de rango</Msg></Obs></Observaciones><CAE></CAE></FECAEDetResponse></FeDetResp>');
        }
        if ($arca->onRequest === 'down') {
            throw new ConnectionException('timeout');
        }

        $cae = '7500000000000'.count($arca->issued);
        $arca->issued[$key($sent['CbteDesde'])] = [...$sent, 'cae' => $cae];

        if ($arca->onRequest === '500') {
            return $reply('<FeCabResp><Resultado>R</Resultado></FeCabResp><Errors><Err><Code>500</Code><Msg>Error interno de aplicación.</Msg></Err></Errors>');
        }
        if ($arca->onRequest === 'empty') {
            return $reply('');
        }
        if ($arca->onRequest === 'lost') {
            throw new ConnectionException('timeout');
        }

        return $reply("<FeCabResp><Resultado>A</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><CbteDesde>{$sent['CbteDesde']}</CbteDesde><Resultado>A</Resultado><CAE>{$cae}</CAE><CAEFchVto>20261225</CAEFchVto></FECAEDetResponse></FeDetResp>");
    }]);
}

/**
 * @param  array<string, mixed>  $customer
 * @param  list<array{0: float, 1: float}>  $lines  [importe con IVA, alícuota]
 * @param  array<string, mixed>  $sale
 */
function makeSale(array $customer = [], array $lines = [[121, 21]], array $sale = []): Sale
{
    $customer = Customer::create(['business_name' => 'Cliente', 'person_type' => 'fisica', 'tax_status' => 'Consumidor Final', 'active' => true, ...$customer]);
    $subtotal = array_sum(array_column($lines, 0));

    $sale = Sale::create([
        'pos_number' => 3, 'voucher_letter' => 'B', 'invoice_number' => 900, 'tax_id' => '', 'date' => now()->toDateString(),
        'discount' => 0, 'surcharge' => 0, 'additional_discount' => 0, 'subtotal' => $subtotal,
        'total' => $subtotal + ($sale['surcharge'] ?? 0) - ($sale['additional_discount'] ?? 0),
        'payment_status' => PaymentStatus::Pending, 'sale_condition' => SaleCondition::Cash, 'customer_id' => $customer->id, ...$sale,
    ]);

    foreach ($lines as $i => [$amount, $rate]) {
        $product = Product::create([
            'sku' => uniqid("ART-{$i}-"), 'name' => "Artículo {$i}", 'unit' => 'UN', 'cost' => 1, 'tax_rate' => $rate, 'min_stock' => 0,
            'category_id' => Category::firstOrCreate(['name' => 'General'])->id, 'active' => true,
        ]);
        $sale->products()->attach($product->id, [
            'sku' => $product->sku, 'name' => $product->name, 'unit' => 'UN', 'quantity' => 1,
            'discount' => 0, 'tax_rate' => $rate, 'unit_price' => $amount, 'subtotal' => $amount,
        ]);
    }

    return $sale;
}

function authorizeSale(Sale $sale)
{
    return test()->post(route('afip.authorize', $sale))->assertRedirect(route('sales.index'));
}

it('autoriza la venta elegida y guarda el comprobante que dio ARCA', function () {
    $other = makeSale();
    $sale = makeSale();

    authorizeSale($sale)->assertSessionHas('success');

    $sale->refresh();
    expect($sale->cae)->toBe('75000000000000')
        ->and($sale->cae_expiration->toDateString())->toBe('2026-12-25')
        ->and($sale->afip_authorized)->toBeTrue()
        ->and($sale->invoice_number)->toBe(1)
        ->and($sale->voucher_code)->toBe(6)
        ->and($other->fresh()->cae)->toBeNull();
    expect($this->arca->sent[0])->toMatchArray(['PtoVta' => '3', 'CbteDesde' => '1', 'ImpTotal' => '121.00', 'ImpNeto' => '100.00', 'ImpIVA' => '21.00']);
});

it('identifica al cliente y elige el comprobante', function (array $customer, array $expected, string $letter) {
    $sale = makeSale($customer);

    authorizeSale($sale)->assertSessionHas('success');

    [$type, $docType, $docNumber, $condition] = $expected;
    expect($this->arca->sent[0])->toMatchArray([
        'CbteTipo' => $type, 'DocTipo' => $docType, 'DocNro' => $docNumber, 'CondicionIVAReceptorId' => $condition,
    ]);
    expect($sale->fresh()->voucher_letter)->toBe($letter);
})->with([
    'inscripto' => [['tax_status' => 'Responsable Inscripto', 'tax_id' => '30-67890123-6'], ['1', '80', '30678901236', '1'], 'A'],
    'inscripto, código corto' => [['tax_status' => 'RI', 'tax_id' => '30678901236'], ['1', '80', '30678901236', '1'], 'A'],
    'monotributo, código corto' => [['tax_status' => 'MO', 'tax_id' => '20123456786'], ['1', '80', '20123456786', '6'], 'A'],
    'exento con CUIT' => [['tax_status' => 'Exento', 'tax_id' => '30678901236'], ['6', '80', '30678901236', '4'], 'B'],
    'consumidor con DNI' => [['dni' => '12345678'], ['6', '96', '12345678', '5'], 'B'],
    'DNI de 7 dígitos' => [['dni' => '5678901'], ['6', '96', '5678901', '5'], 'B'],
    'DNI cargado como CUIT' => [['tax_id' => '12345678'], ['6', '96', '12345678', '5'], 'B'],
    'sin documento' => [[], ['6', '99', '0', '5'], 'B'],
]);

it('no llama a ARCA si la venta no se puede facturar', function (Closure $makeSale, string $error) {
    $sale = $makeSale();

    authorizeSale($sale);

    expect(session('error'))->toContain($error);
    Http::assertNothingSent();
})->with([
    'ya autorizada' => [fn () => makeSale(sale: ['cae' => '123', 'afip_authorized' => true]), 'ya está autorizada'],
    'cancelada' => [fn () => makeSale(sale: ['payment_status' => PaymentStatus::Cancelled]), 'venta cancelada'],
    'factura A sin CUIT' => [fn () => makeSale(['tax_status' => 'RI', 'dni' => '12345678']), 'necesita un CUIT'],
    'sin artículos' => [fn () => makeSale(lines: [], sale: ['total' => 100]), 'no tiene artículos'],
    'alícuota inexistente' => [fn () => makeSale(lines: [[100, 19]]), 'alícuota de IVA'],
]);

it('no vuelve a emitir una factura ya autorizada', function () {
    $sale = makeSale();

    authorizeSale($sale)->assertSessionHas('success');
    authorizeSale($sale)->assertSessionHas('error');

    expect($this->arca->issued)->toHaveCount(1);
});

it('no autoriza mientras otra factura del punto de venta está en curso', function () {
    $sale = makeSale();
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('block')->andThrow(new LockTimeoutException);
    Cache::partialMock()->shouldReceive('lock')->with('afip-authorize:3', 180)->andReturn($lock);

    authorizeSale($sale)->assertSessionHas('error');

    Http::assertNothingSent();
});

it('cierra neto más IVA con el total', function (array $lines, array $sale, string $total) {
    authorizeSale(makeSale(lines: $lines, sale: $sale))->assertSessionHas('success');

    $sent = $this->arca->sent[0];
    preg_match_all('/<BaseImp>(.*?)<\/BaseImp><Importe>(.*?)<\/Importe>/', $sent['body'], $taxes);
    $cents = fn ($amount) => (int) round($amount * 100);

    expect($sent['ImpTotal'])->toBe($total)
        ->and($cents($sent['ImpNeto']) + $cents($sent['ImpIVA']))->toBe($cents($total))
        ->and($cents(array_sum($taxes[1])))->toBe($cents($sent['ImpNeto']))
        ->and($cents(array_sum($taxes[2])))->toBe($cents($sent['ImpIVA']));
})->with([
    'recargo' => [[[121, 21]], ['surcharge' => 12.10], '133.10'],
    'descuento' => [[[121, 21]], ['additional_discount' => 21], '100.00'],
    'varias alícuotas con recargo' => [[[121, 21], [110.5, 10.5], [50, 0]], ['surcharge' => 33.33], '314.83'],
    'redondeos' => [[[0.99, 21], [33.33, 21], [66.67, 10.5], [10.01, 27]], ['additional_discount' => 7.77], '103.23'],
]);

it('reparte el recargo entre las alícuotas según su peso', function () {
    authorizeSale(makeSale(lines: [[121, 21], [110.5, 10.5]], sale: ['surcharge' => 23.15]));

    expect($this->arca->sent[0]['body'])
        ->toContain('<Id>5</Id><BaseImp>110.00</BaseImp><Importe>23.10</Importe>')
        ->toContain('<Id>4</Id><BaseImp>110.00</BaseImp><Importe>11.55</Importe>');
});

it('emite factura C si la empresa es monotributista o exenta', function (string $status, array $customer) {
    Setting::first()->update(['tax_status' => $status]);
    $sale = makeSale($customer, [[121, 21], [110.5, 10.5]], ['surcharge' => 10]);

    authorizeSale($sale)->assertSessionHas('success');

    expect($this->arca->sent[0])
        ->toMatchArray(['CbteTipo' => '11', 'ImpTotal' => '241.50', 'ImpNeto' => '241.50', 'ImpIVA' => '0.00'])
        ->and($this->arca->sent[0]['body'])->not->toContain('<Iva>');
    expect($sale->fresh())->voucher_letter->toBe('C')->voucher_code->toBe(11)->invoice_number->toBe(1);
})->with([
    'monotributo a consumidor' => ['Monotributo', []],
    'monotributo a inscripto' => ['Monotributo', ['tax_status' => 'RI', 'tax_id' => '30678901236']],
    'exento' => ['Exento', ['dni' => '12345678']],
]);

it('el PDF de la factura C no discrimina IVA', function () {
    $sale = makeSale(sale: ['voucher_letter' => 'C', 'cae' => '1', 'surcharge' => 10]);

    $html = fn () => view('pdf.factura', ['factura' => $sale->fresh(['customer', 'products']), 'empresa' => Setting::first()])->render();

    // 1 artículo + 9 filas vacías, todas con las mismas 7 columnas.
    expect(substr_count($html(), '<td>&nbsp;</td>'))->toBe(63);
    expect($html())->toContain('Cód. 11')->toContain('Recargo')->not->toContain('IVA 21%')->not->toContain('21.00%');

    $sale->update(['voucher_letter' => 'B']);
    expect($html())->toContain('IVA 21%');
});

it('muestra el motivo si ARCA rechaza y permite corregir y reintentar', function () {
    $sale = makeSale();
    $this->arca->onRequest = 'reject';

    authorizeSale($sale);

    expect(session('error'))->toContain('[10016] Fecha fuera de rango');
    expect($sale->fresh())->cae->toBeNull()->afip_voucher->toBeNull();

    $this->arca->onRequest = null;
    authorizeSale($sale)->assertSessionHas('success');
});

it('recupera el CAE si se cortó la conexión después de emitir', function () {
    $sale = makeSale();
    $this->arca->onRequest = 'lost';
    authorizeSale($sale)->assertSessionHas('error');
    expect($sale->fresh()->cae)->toBeNull();

    // Aunque en el medio se facture otra venta igual.
    $this->arca->onRequest = null;
    $other = makeSale();
    authorizeSale($other)->assertSessionHas('success');
    authorizeSale($sale)->assertSessionHas('success');

    expect($this->arca->issued)->toHaveCount(2)
        ->and($sale->fresh())->cae->toBe('75000000000000')->invoice_number->toBe(1)
        ->and($other->fresh())->cae->toBe('75000000000001')->invoice_number->toBe(2);
});

it('no duplica la factura si ARCA emite pero responde con un error interno', function (string $response) {
    $sale = makeSale();
    $this->arca->onRequest = $response;
    authorizeSale($sale)->assertSessionHas('error');
    expect($sale->fresh()->hasUnconfirmedAuthorization())->toBeTrue();

    $this->arca->onRequest = null;
    authorizeSale($sale)->assertSessionHas('success');

    expect($this->arca->issued)->toHaveCount(1)
        ->and($sale->fresh()->cae)->toBe('75000000000000');
})->with(['500', 'empty']);

it('recupera el CAE aunque después cambien los datos del cliente', function (array $changes) {
    $sale = makeSale(['tax_status' => 'RI', 'tax_id' => '30678901236']);
    $this->arca->onRequest = 'lost';
    authorizeSale($sale);
    $sale->customer->update($changes);

    $this->arca->onRequest = null;
    authorizeSale($sale)->assertSessionHas('success');

    expect($this->arca->issued)->toHaveCount(1)
        ->and($sale->fresh())->cae->toBe('75000000000000')->voucher_letter->toBe('A');
})->with([
    'otro CUIT' => [['tax_id' => '20123456786']],
    'sin CUIT' => [['tax_id' => null]],
]);

it('emite si el número enviado lo usó otro sistema', function () {
    $sale = makeSale(['dni' => '12345678']);
    $this->arca->onRequest = 'down';
    authorizeSale($sale);
    $this->arca->issued['6-3-1'] = ['DocNro' => '87654321', 'ImpTotal' => '121.00', 'cae' => '999'];

    $this->arca->onRequest = null;
    authorizeSale($sale)->assertSessionHas('success');

    expect($sale->fresh())->invoice_number->toBe(2)->cae->not->toBe('999');
});

it('emite al reintentar si el envío anterior nunca llegó', function () {
    $sale = makeSale();
    $this->arca->onRequest = 'down';
    authorizeSale($sale)->assertSessionHas('error');

    // El número que había reservado lo usó otra venta.
    $this->arca->onRequest = null;
    authorizeSale(makeSale())->assertSessionHas('success');
    authorizeSale($sale)->assertSessionHas('success');

    expect($this->arca->issued)->toHaveCount(2)
        ->and($sale->fresh()->invoice_number)->toBe(2);
});

it('no deja cancelar ni editar una venta enviada sin confirmar', function () {
    $sale = makeSale();
    $this->arca->onRequest = 'lost';
    authorizeSale($sale);

    $service = app(SaleService::class);
    expect(fn () => $service->cancel($sale->fresh()))->toThrow(RuntimeException::class, 'falta confirmar')
        ->and(fn () => $service->update($sale->fresh(), ['surcharge' => 50]))->toThrow(RuntimeException::class, 'falta confirmar');
});

it('no autoriza sin permiso', function () {
    $sale = makeSale();

    $this->actingAs(User::factory()->create()->assignRole('cliente'))
        ->post(route('afip.authorize', $sale));

    Http::assertNothingSent();
    expect($sale->fresh()->cae)->toBeNull();
});

it('autoriza también desde el asistente de Telegram', function () {
    $sale = makeSale();
    $params = ['sale_id' => $sale->id, 'send_email' => false];

    expect((new AuthorizeInvoiceFunction)->execute($params, $this->admin))->toMatchArray([
        'success' => true, 'numero' => 1, 'cae' => '75000000000000', 'vencimiento_cae' => '2026-12-25',
    ]);

    $this->arca->onRequest = 'reject';
    $rejected = (new AuthorizeInvoiceFunction)->execute([...$params, 'sale_id' => makeSale()->id], $this->admin);
    expect($rejected['message'])->toContain('Fecha fuera de rango');
});

it('autoriza desde el asistente de Telegram y manda la factura por correo al cliente', function () {
    Illuminate\Support\Facades\Mail::fake();
    $sale = makeSale(['email' => 'cliente@example.com']);

    $result = (new AuthorizeInvoiceFunction)->execute(['sale_id' => $sale->id, 'send_email' => true], $this->admin);

    expect($result)->toMatchArray(['success' => true, 'email_enviado' => true]);
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\InvoiceMail::class, fn ($mail) => $mail->hasTo('cliente@example.com') && $mail->saleId === $sale->id);
});

it('el correo de la factura lleva el PDF adjunto', function () {
    $sale = makeSale(['email' => 'cliente@example.com'], sale: ['cae' => '75000000000001', 'afip_authorized' => true]);

    $mail = new App\Mail\InvoiceMail($sale->id);

    expect($mail->envelope()->subject)->toContain('Factura')
        ->and($mail->attachments())->toHaveCount(1)
        ->and($mail->render())->toContain('75000000000001');
});

it('autoriza igual y avisa si no se pudo mandar el correo de la factura', function () {
    Illuminate\Support\Facades\Mail::shouldReceive('to')->andThrow(new Exception('SMTP caído'));
    $sale = makeSale(['email' => 'cliente@example.com']);

    $result = (new AuthorizeInvoiceFunction)->execute(['sale_id' => $sale->id, 'send_email' => true], $this->admin);

    expect($result)->toMatchArray(['success' => true, 'email_enviado' => false])
        ->and($result['message'])->toContain('SMTP caído')
        ->and($sale->fresh()->afip_authorized)->toBeTruthy();
});
