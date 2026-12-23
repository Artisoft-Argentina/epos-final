<?php

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

it('TIE-21 guarda los colores de la tienda y la factura automática', function () {
    $this->signIn('admin');

    $this->post(route('empresa.store'), [
        'business_name' => 'Ferretería Norte SA', 'shop_primary_color' => '#0B7D6E', 'shop_accent_color' => '#1a2b3c', 'auto_invoice_online' => true,
    ])->assertRedirect(route('empresa.index'))->assertSessionHas('success');

    expect(Setting::first())
        ->shop_primary_color->toBe('#0B7D6E')
        ->shop_accent_color->toBe('#1a2b3c')
        ->auto_invoice_online->toBeTrue();
});

it('TIE-21 la factura automática viene apagada y los colores vacíos', function () {
    expect(Setting::first())->auto_invoice_online->toBeFalse()->shop_primary_color->toBeNull()->shop_accent_color->toBeNull();
});

it('TIE-21 rechaza un color mal escrito', function (string $color) {
    $this->signIn('admin');

    $this->post(route('empresa.store'), ['shop_primary_color' => $color, 'shop_accent_color' => $color])
        ->assertSessionHasErrors(['shop_primary_color', 'shop_accent_color']);

    expect(Setting::first()->shop_primary_color)->toBeNull();
})->with(['rojo', '0B7D6E', '#12345', '#GGGGGG', '#0B7D6E00', 'red; background: url(x)']);

it('TIE-21 dejar el color vacío vuelve a los colores de siempre', function () {
    $this->signIn('admin');
    Setting::first()->update(['shop_primary_color' => '#0B7D6E']);

    $this->post(route('empresa.store'), ['business_name' => 'Norte SA', 'shop_primary_color' => ''])->assertSessionHasNoErrors();

    expect(Setting::first()->shop_primary_color)->toBeNull();
});

it('TIE-21 el vendedor no puede cambiar la configuración de la tienda', function () {
    $this->signIn('vendedor');

    $this->post(route('empresa.store'), ['auto_invoice_online' => true, 'shop_primary_color' => '#0B7D6E'])->assertForbidden();

    expect(Setting::first())->auto_invoice_online->toBeFalse()->shop_primary_color->toBeNull();
});

it('TIE-22 la tienda recibe los colores configurados, o ninguno', function () {
    $this->get(route('shop.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('shop.primary_color', null)->where('shop.accent_color', null));

    Setting::first()->update(['shop_primary_color' => '#0B7D6E', 'shop_accent_color' => '#112233']);

    $this->get(route('shop.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('shop.primary_color', '#0B7D6E')->where('shop.accent_color', '#112233'));
});
