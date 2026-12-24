<?php

use App\Enums\PaymentStatus;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer(['tax_id' => '30678901236', 'tax_status' => 'Responsable Inscripto']);
    $this->product = $this->createProduct();
    Cache::put('afip_auth_wsfe', ['token' => 'TOKEN', 'sign' => 'SIGN']);
    fakeCreditNoteArca();
    $this->signIn('admin');
});

/**
 * ARCA simulado: numera por tipo de comprobante y recuerda lo emitido. `$mode`: null autoriza, 'reject'
 * rechaza, 'lost' emite y corta la conexión.
 */
function fakeCreditNoteArca(): void
{
    test()->arca = (object) ['issued' => [], 'sent' => [], 'mode' => null];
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
        foreach (['PtoVta', 'CbteTipo', 'DocTipo', 'DocNro', 'CbteDesde', 'CbteFch', 'ImpTotal', 'ImpNeto', 'ImpIVA'] as $tag) {
            $sent[$tag] = $field($tag);
        }
        $arca->sent[] = $sent;

        if ($arca->mode === 'reject') {
            return $reply('<FeCabResp><Resultado>R</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><Resultado>R</Resultado><Observaciones><Obs><Code>10016</Code><Msg>Fecha fuera de rango</Msg></Obs></Observaciones><CAE></CAE></FECAEDetResponse></FeDetResp>');
        }

        $cae = '7600000000000'.count($arca->issued);
        $arca->issued[$key($sent['CbteDesde'])] = [...$sent, 'cae' => $cae];

        if ($arca->mode === 'lost') {
            throw new ConnectionException('timeout');
        }

        return $reply("<FeCabResp><Resultado>A</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><CbteDesde>{$sent['CbteDesde']}</CbteDesde><Resultado>A</Resultado><CAE>{$cae}</CAE><CAEFchVto>20261225</CAEFchVto></FECAEDetResponse></FeDetResp>");
    }]);
}

/**
 * Una factura ya autorizada en ARCA, con entrega hecha y una parte pagada.
 *
 * @param  array<string, mixed>  $attributes
 */
function authorizedSale(array $attributes = [], float $paid = 500): Sale
{
    $sale = test()->createSale(test()->seller, test()->customer, test()->product, 2, ['payment_amount' => $paid]);
    $sale->forceFill([
        'cae' => '74123456789012', 'cae_expiration' => '2026-12-30', 'afip_authorized' => true,
        'voucher_code' => 6, 'voucher_letter' => 'B', 'invoice_number' => 41, ...$attributes,
    ])->save();

    return $sale->fresh();
}

function issueCreditNote(Sale $sale, array $data = [])
{
    return test()->post(route('credit-notes.store', $sale), $data);
}

it('ARC-11 emite la nota de crédito del mismo tipo y la asocia a la factura', function (string $letter, int $type, int $invoiceType) {
    $sale = authorizedSale(['voucher_letter' => $letter, 'voucher_code' => $invoiceType]);

    issueCreditNote($sale, ['reason' => 'Devolución'])->assertRedirect(route('sales.show', $sale))->assertSessionHas('success');

    $note = CreditNote::query()->sole();
    expect($this->arca->sent)->toHaveCount(1)
        ->and($this->arca->sent[0])->toMatchArray(['CbteTipo' => (string) $type, 'PtoVta' => (string) $sale->pos_number, 'ImpTotal' => '3000.00', 'DocNro' => '30678901236'])
        ->and($this->arca->sent[0]['CbteFch'])->toBe(now()->format('Ymd'))
        ->and($this->arca->sent[0]['body'])
        ->toContain("<CbtesAsoc><CbteAsoc><Tipo>{$invoiceType}</Tipo><PtoVta>{$sale->pos_number}</PtoVta><Nro>41</Nro><Cuit>30710955057</Cuit>")
        ->and($note->sale_id)->toBe($sale->id)
        ->and($note->voucher_code)->toBe($type)
        ->and($note->voucher_letter)->toBe($letter)
        ->and($note->credit_note_number)->toBe(1)
        ->and($note->cae)->toBe('76000000000000')
        ->and($note->cae_expiration->toDateString())->toBe('2026-12-25')
        ->and((float) $note->total)->toBe(3000.0)
        ->and($note->reason)->toBe('Devolución')
        ->and($note->user_id)->toBe(auth()->id());
})->with([
    'factura A' => ['A', 3, 1],
    'factura B' => ['B', 8, 6],
    'factura C' => ['C', 13, 11],
]);

it('ARC-11 numera las notas de crédito aparte de las facturas', function () {
    authorizedSale();
    $second = authorizedSale(['invoice_number' => 42, 'cae' => '74123456789013']);

    issueCreditNote(authorizedSale(['invoice_number' => 43, 'cae' => '74123456789014']));
    issueCreditNote($second);

    expect(CreditNote::query()->orderBy('credit_note_number')->pluck('credit_note_number')->all())->toBe([1, 2]);
});

it('ARC-12 deja la venta sin efecto: repone el stock, acredita lo pagado y no cuenta en los totales', function () {
    $sale = authorizedSale();
    expect($this->stockOf($this->product))->toBe(8);

    issueCreditNote($sale)->assertSessionHas('success');

    $sale->refresh();
    expect($sale->payment_status)->toBe(PaymentStatus::Cancelled)
        ->and($this->stockOf($this->product))->toBe(10)
        ->and((float) Customer::query()->find($this->customer->id)->credit)->toBe(500.0)
        ->and(Sale::query()->notCancelled()->count())->toBe(0)
        ->and(StockMovement::query()->where('type', StockMovement::TYPE_RETURN)->sole()->reason)
        ->toContain('nota de crédito B')->toContain('-00000001');
});

it('ARC-13 no emite la nota de crédito si la factura no lo permite y no llama a ARCA', function (Closure $sale, string $error) {
    $sale = $sale();

    issueCreditNote($sale)->assertSessionHas('error');

    expect(session('error'))->toContain($error)
        ->and(CreditNote::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'sin CAE' => [fn () => authorizedSale(['cae' => null, 'afip_authorized' => false]), 'factura autorizada'],
    'venta cancelada' => [fn () => authorizedSale(['payment_status' => PaymentStatus::Cancelled]), 'cancelada'],
]);

it('ARC-13 no emite dos notas de crédito de la misma factura', function () {
    $sale = authorizedSale();

    issueCreditNote($sale)->assertSessionHas('success');
    issueCreditNote($sale)->assertSessionHas('error');

    expect(CreditNote::query()->count())->toBe(1)
        ->and($this->arca->sent)->toHaveCount(1)
        ->and((float) Customer::query()->find($this->customer->id)->credit)->toBe(500.0);
});

it('ARC-13 solo la emite quien tiene el permiso', function () {
    $sale = authorizedSale();
    $this->signIn('vendedor');

    issueCreditNote($sale)->assertForbidden();

    expect(CreditNote::query()->count())->toBe(0)
        ->and($sale->fresh()->payment_status)->not->toBe(PaymentStatus::Cancelled);
});

it('ARC-14 si ARCA rechaza la nota, la venta queda igual y se puede reintentar', function () {
    $sale = authorizedSale();
    $this->arca->mode = 'reject';

    issueCreditNote($sale)->assertSessionHas('error');

    expect(session('error'))->toContain('Fecha fuera de rango')
        ->and(CreditNote::query()->count())->toBe(0)
        ->and($sale->fresh()->payment_status)->not->toBe(PaymentStatus::Cancelled)
        ->and($this->stockOf($this->product))->toBe(8);

    $this->arca->mode = null;
    issueCreditNote($sale)->assertSessionHas('success');

    expect(CreditNote::query()->sole()->cae)->not->toBeNull();
});

it('ARC-14 si ARCA no responde, el reintento toma la nota ya emitida sin duplicarla', function () {
    $sale = authorizedSale();
    $this->arca->mode = 'lost';

    issueCreditNote($sale)->assertSessionHas('error');

    expect(session('error'))->toContain('pudo haber quedado emitida')
        ->and(CreditNote::query()->sole()->cae)->toBeNull()
        ->and($sale->fresh()->payment_status)->not->toBe(PaymentStatus::Cancelled);

    $this->arca->mode = null;
    issueCreditNote($sale)->assertSessionHas('success');

    $note = CreditNote::query()->sole();
    expect($this->arca->issued)->toHaveCount(1)
        ->and($note->cae)->toBe('76000000000000')
        ->and($note->credit_note_number)->toBe(1)
        ->and($sale->fresh()->payment_status)->toBe(PaymentStatus::Cancelled)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('ARC-14 si el número enviado es de otro comprobante, emite uno nuevo', function () {
    $sale = authorizedSale();
    $this->arca->mode = 'lost';
    issueCreditNote($sale);
    $this->arca->issued = [];
    $this->arca->mode = null;

    issueCreditNote($sale)->assertSessionHas('success');

    expect($this->arca->issued)->toHaveCount(1)
        ->and(CreditNote::query()->sole()->cae)->not->toBeNull();
});

it('ARC-15 baja el PDF de la nota de crédito con su número, su CAE y el tipo de comprobante', function () {
    $sale = authorizedSale();
    issueCreditNote($sale);

    $response = $this->get(route('credit-notes.pdf', $sale))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('nota-credito-1.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('ARC-15 el PDF de la nota de crédito muestra su título, su CAE y su numeración', function () {
    $sale = authorizedSale();
    issueCreditNote($sale);
    $note = $sale->creditNote()->first();

    $html = view('pdf.factura', [
        'factura' => (clone $sale->load(['customer', 'products']))->forceFill(['invoice_number' => $note->credit_note_number, 'cae' => $note->cae]),
        'empresa' => App\Models\Setting::first(),
        'titulo' => 'NOTA DE CRÉDITO',
        'codigo' => '08',
    ])->render();

    expect($html)->toContain('NOTA DE CRÉDITO')->toContain('Cód. 08')->toContain('76000000000000')->toContain('Comp. Nro: 00000001');
});

it('ARC-15 no genera el PDF de una venta sin nota de crédito', function () {
    $sale = authorizedSale();

    $this->from(route('sales.show', $sale))->get(route('credit-notes.pdf', $sale))
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHas('error');
});

it('ARC-17 rechaza un motivo de más de 255 caracteres sin llamar a ARCA', function () {
    $sale = authorizedSale();

    issueCreditNote($sale, ['reason' => str_repeat('a', 256)])->assertSessionHasErrors('reason');

    expect(CreditNote::query()->count())->toBe(0)
        ->and($sale->fresh()->isCancelled())->toBeFalse();
    Http::assertNothingSent();
});

it('ARC-17 guarda el motivo y lo muestra en el detalle de la venta', function () {
    $sale = authorizedSale();

    issueCreditNote($sale, ['reason' => 'Mercadería devuelta por el cliente'])->assertSessionHas('success');

    $this->get(route('sales.show', $sale))->assertInertia(fn ($page) => $page
        ->where('factura.credit_note.reason', 'Mercadería devuelta por el cliente'));
});

it('ARC-17 emite la nota sin motivo cuando no se escribe', function () {
    $sale = authorizedSale();

    issueCreditNote($sale, ['reason' => ''])->assertSessionHas('success');

    expect(CreditNote::query()->sole()->reason)->toBeNull();
});
