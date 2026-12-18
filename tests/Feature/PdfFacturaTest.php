<?php

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct();
});

it('ARC-04 baja el PDF de la factura autorizada', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false]);
    $sale->forceFill(['cae' => '74123456789012', 'cae_expiration' => '2026-12-30', 'afip_authorized' => true])->save();

    $response = $this->get(route('sales.pdf', $sale))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain("factura-{$sale->invoice_number}.pdf")
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('ARC-04 muestra en la factura el CAE, su vencimiento, la letra y los importes de la venta', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false]);
    $sale->forceFill(['cae' => '74123456789012', 'cae_expiration' => '2026-12-30', 'afip_authorized' => true])->save();

    $html = view('pdf.factura', ['factura' => $sale->load(['customer', 'products']), 'empresa' => Setting::first()])->render();

    expect($html)
        ->toContain('74123456789012')
        ->toContain('30/12/2026')
        ->toContain('Comp. Nro: '.str_pad((string) $sale->invoice_number, 8, '0', STR_PAD_LEFT))
        ->toContain('<div class="letra-factura">'.$sale->voucher_letter.'</div>')
        ->toContain('$'.number_format((float) $sale->total, 2))
        ->toContain('Ferretería Sur')
        ->toContain('Empresa de Prueba');
});

it('ARC-04 no genera el PDF de una venta sin CAE', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);

    $this->from(route('sales.show', $sale))->get(route('sales.pdf', $sale))
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHas('error');
});
