<?php

use App\Enums\PaymentStatus;
use App\Models\CreditNote;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seller = $this->signIn('vendedor');
    $this->sale = $this->createSale($this->seller, $this->createCustomer(), $this->createProduct());

    // Credencial de ARCA ya obtenida: acá se prueba la factura, no el login.
    Cache::put('afip_auth_wsfe', ['token' => 'TOKEN', 'sign' => 'SIGN']);
});

/** ARCA simulado. Los casos de error y reintento están en AfipAuthorizationTest. */
function answerFromArca(string $result): void
{
    Http::fake(['wswhomo.afip.gov.ar/*' => function (Request $request) use ($result) {
        $method = str_contains($request->body(), 'FECompUltimoAutorizado') ? 'FECompUltimoAutorizado' : 'FECAESolicitar';
        $xml = $method === 'FECompUltimoAutorizado' ? '<CbteNro>41</CbteNro>' : $result;

        return Http::response('<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            ."<{$method}Response xmlns=\"http://ar.gov.afip.dif.FEV1/\"><{$method}Result>{$xml}</{$method}Result></{$method}Response></soap:Body></soap:Envelope>");
    }]);
}

it('ARC-01 autoriza una venta y muestra el CAE', function () {
    answerFromArca('<FeCabResp><Resultado>A</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><CbteDesde>42</CbteDesde>'
        .'<Resultado>A</Resultado><CAE>75000000000001</CAE><CAEFchVto>20261231</CAEFchVto></FECAEDetResponse></FeDetResp>');

    visit('/sales')
        ->click('[aria-label="Autorizar AFIP"]')
        ->assertSee('75000000000001')
        ->assertPresent('[aria-label="Descargar PDF"]')
        ->assertNotPresent('[aria-label="Editar"]');

    expect($this->sale->fresh())->cae->toBe('75000000000001')->invoice_number->toBe(42);
});

it('ARC-02 muestra el motivo si ARCA rechaza la factura', function () {
    answerFromArca('<FeCabResp><Resultado>R</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><Resultado>R</Resultado>'
        .'<Observaciones><Obs><Code>10016</Code><Msg>Fecha fuera de rango</Msg></Obs></Observaciones><CAE></CAE></FECAEDetResponse></FeDetResp>');

    visit('/sales')
        ->click('[aria-label="Autorizar AFIP"]')
        ->assertSee('Fecha fuera de rango')
        ->assertPresent('[aria-label="Autorizar AFIP"]');

    expect($this->sale->fresh())->cae->toBeNull()->payment_status->toBe(PaymentStatus::Pending);
});

it('ARC-03 no deja cancelar una factura autorizada', function () {
    $this->sale->update(['cae' => '75000000000001', 'afip_authorized' => true]);

    visit('/sales')
        ->click('[aria-label="Cancelar venta"]')
        ->click('internal:role=dialog >> internal:role=button[name="Cancelar venta"i]')
        ->assertSee('No se puede cancelar una factura autorizada');

    expect($this->sale->fresh()->payment_status)->toBe(PaymentStatus::Pending);
});

it('ARC-16 emite la nota de crédito desde el detalle de la venta', function () {
    $this->sale->forceFill(['cae' => '75000000000001', 'afip_authorized' => true, 'voucher_code' => 6, 'voucher_letter' => 'B', 'invoice_number' => 41])->save();
    answerFromArca('<FeCabResp><Resultado>A</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><CbteDesde>7</CbteDesde>'
        .'<Resultado>A</Resultado><CAE>76000000000001</CAE><CAEFchVto>20261231</CAEFchVto></FECAEDetResponse></FeDetResp>');
    $this->signIn('admin');

    visit("/sales/{$this->sale->id}")
        ->click('internal:role=button[name="Emitir nota de crédito"i]')
        ->click('internal:role=dialog >> internal:role=button[name="Emitir nota de crédito"i]')
        ->assertSee('Nota de crédito emitida en ARCA')
        ->assertSee('76000000000001')
        ->assertNotPresent('internal:role=button[name="Emitir nota de crédito"i]');

    expect($this->sale->fresh()->payment_status)->toBe(PaymentStatus::Cancelled)
        ->and(CreditNote::query()->sole())->credit_note_number->toBe(7);
});

it('ARC-18 escribe el motivo en el diálogo de la nota de crédito', function () {
    $this->sale->forceFill(['cae' => '75000000000001', 'afip_authorized' => true, 'voucher_code' => 6, 'voucher_letter' => 'B', 'invoice_number' => 41])->save();
    answerFromArca('<FeCabResp><Resultado>A</Resultado></FeCabResp><FeDetResp><FECAEDetResponse><CbteDesde>7</CbteDesde>'
        .'<Resultado>A</Resultado><CAE>76000000000001</CAE><CAEFchVto>20261231</CAEFchVto></FECAEDetResponse></FeDetResp>');
    $this->signIn('admin');

    visit("/sales/{$this->sale->id}")
        ->click('internal:role=button[name="Emitir nota de crédito"i]')
        ->fill('confirm-action-reason', 'Devolución del cliente')
        ->click('internal:role=dialog >> internal:role=button[name="Emitir nota de crédito"i]')
        ->assertSee('Nota de crédito emitida en ARCA')
        ->assertSee('Devolución del cliente');

    expect(CreditNote::query()->sole())->reason->toBe('Devolución del cliente');
});
