<?php

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, SettingsSeeder::class]);
    $this->actingAs(User::factory()->create()->assignRole('superadmin'));
});

it('muestra la configuración de AFIP', function () {
    Setting::first()->update(['tax_id' => '30712345678', 'afip_environment' => 'produccion', 'pos_number' => 4]);

    $this->get('/settings/afip')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('settings/afip')
        ->where('config.cuit', '30712345678')
        ->where('config.ambiente', 'produccion')
        ->where('config.punto_venta', 4));
});

it('guarda MercadoPago y nunca expone el token completo', function () {
    $this->post('/settings/mercadopago', [
        'access_token' => 'TEST-1234567890-secreto',
        'public_key' => 'TEST-public-key',
        'ambiente' => 'production',
    ])->assertSessionHasNoErrors();

    expect(Setting::first())
        ->mp_access_token->toBe('TEST-1234567890-secreto')
        ->mp_environment->toBe('production');

    $this->get('/settings/mercadopago')
        ->assertOk()
        ->assertDontSee('TEST-1234567890-secreto')
        ->assertInertia(fn (Assert $page) => $page
            ->where('config.configured', true)
            ->where('config.ambiente', 'production')
            ->where('config.public_key', 'TEST-public-key'));
});
