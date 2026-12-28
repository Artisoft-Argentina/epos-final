<?php

use App\Models\Customer;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('CLI-01 da de alta un cliente', function () {
    $this->signIn('vendedor');

    $page = visit('/customers/create')
        ->fill('business_name', 'Juan Pérez')
        ->fill('dni', '30111222');

    $this->pick($page, 'Seleccionar condición', 'Consumidor Final')
        ->press('Guardar Cliente')
        ->assertPathIs('/customers')
        ->assertSee('Juan Pérez');

    expect(Customer::query()->sole()->tax_status)->toBe('Consumidor Final');
});

it('CLI-02 muestra en la ficha del cliente lo que debe', function () {
    $seller = $this->signIn('vendedor');
    $customer = $this->createCustomer();
    $this->createSale($seller, $customer, $this->createProduct(), 2, ['payment_amount' => 1000]);

    visit("/customers/{$customer->id}")
        ->assertSee('Ferretería Sur')
        ->assertSee('2.000,00')
        ->assertNoJavaScriptErrors();
});

it('ARC-10 completa con lo de ARCA los datos de un cliente ya cargado, desde su edición', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer(['business_name' => 'Nombre viejo', 'person_type' => 'juridica', 'tax_id' => '30710955057', 'dni' => null]);
    Setting::first()->update(['afip_environment' => 'homologacion']);
    Cache::put('afip_auth_ws_sr_constancia_inscripcion', ['token' => 't', 'sign' => 's']);
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response('<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><ns2:getPersonaResponse xmlns:ns2="http://a5.soap.ws.server.puc.sr/"><personaReturn><datosGenerales><razonSocial>FERRETERIA SUR SRL</razonSocial><domicilioFiscal><direccion>AV COLON 123</direccion><localidad>Córdoba</localidad><descripcionProvincia>Córdoba</descripcionProvincia><idProvincia>4</idProvincia><codPostal>5000</codPostal></domicilioFiscal></datosGenerales><datosRegimenGeneral><impuesto><idImpuesto>30</idImpuesto></impuesto></datosRegimenGeneral></personaReturn></ns2:getPersonaResponse></soap:Body></soap:Envelope>')]);

    visit("/customers/{$customer->id}/edit")
        ->click('Buscar en ARCA')
        ->wait(2)
        ->assertValue('business_name', 'FERRETERIA SUR SRL')
        ->assertValue('address', 'AV COLON 123')
        ->assertNoJavaScriptErrors();

    expect($customer->fresh()->business_name)->toBe('Nombre viejo');
});

it('ARC-10 si ARCA no encuentra el número avisa y conserva los datos del cliente', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer(['person_type' => 'juridica', 'tax_id' => '30710955057', 'dni' => null]);
    Setting::first()->update(['afip_environment' => 'homologacion']);
    Cache::put('afip_auth_ws_sr_constancia_inscripcion', ['token' => 't', 'sign' => 's']);
    Http::fake(['awshomo.afip.gov.ar/*' => Http::response('<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><soap:Fault><faultstring>No existe persona con ese Id</faultstring></soap:Fault></soap:Body></soap:Envelope>', 500)]);

    visit("/customers/{$customer->id}/edit")
        ->click('Buscar en ARCA')
        ->wait(2)
        ->assertPresent('[role="alert"]')
        ->assertValue('business_name', 'Ferretería Sur')
        ->assertNoJavaScriptErrors();
});

it('CLI-18 vincula un cliente con el usuario de la tienda buscándolo por nombre', function () {
    $this->signIn('admin');
    $customer = $this->createCustomer();
    $user = App\Models\User::factory()->create(['name' => 'Marta Gómez', 'email' => 'marta@example.com'])->assignRole('cliente');

    visit("/customers/{$customer->id}")
        ->fill('user-link-query', 'gómez')
        ->waitForText('marta@example.com')
        ->click('Vincular')
        ->waitForText('Desvincular')
        ->assertSee('marta@example.com')
        ->assertNoJavaScriptErrors();

    expect($customer->fresh()->user_id)->toBe($user->id);
});

it('CLI-22 une un cliente duplicado desde la ficha', function () {
    $admin = $this->signIn('admin');
    $keep = $this->createCustomer(['business_name' => 'Ferretería Sur']);
    $duplicate = $this->createCustomer(['business_name' => 'Ferreteria Sur SRL', 'dni' => '99887766']);
    $this->createSale($admin, $duplicate, $this->createProduct(), 1, ['auto_delivery' => false]);

    visit("/customers/{$keep->id}")
        ->fill('duplicate-search-query', 'SRL')
        ->waitForText('Ferreteria Sur SRL')
        ->click('[type="button"]:has-text("Unir")')
        ->click('internal:role=dialog >> internal:role=button[name="Unir clientes"i]')
        ->waitForText('Clientes unidos')
        ->assertNoJavaScriptErrors();

    expect($keep->fresh()->sales()->count())->toBe(1)
        ->and(App\Models\Customer::query()->find($duplicate->id))->toBeNull();
});
