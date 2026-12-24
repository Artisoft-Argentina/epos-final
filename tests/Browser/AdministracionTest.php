<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('ADM-01 crea un usuario y le asigna el rol', function () {
    $this->signIn('superadmin');

    $page = visit('/users/create')
        ->fill('name', 'Vendedor Nuevo')
        ->fill('email', 'nuevo@example.com')
        ->fill('password', 'clave-segura');
    $page = $this->pick($page, 'Seleccionar rol', 'vendedor');
    $this->pick($page, 'Seleccionar PV', 'Principal')
        ->press('[type="submit"]')
        ->assertPathIs('/users')
        ->assertSee('Vendedor Nuevo');

    $user = User::query()->where('email', 'nuevo@example.com')->sole();
    expect($user->hasRole('vendedor'))->toBeTrue()->and($user->point_of_sale_id)->not->toBeNull();
});

it('ADM-02 abre todas las pantallas del menú sin errores', function (string $path) {
    $this->signIn('superadmin');
    $this->createProduct();
    $this->createCustomer();

    visit($path)->assertPresent('#app')->assertNoJavaScriptErrors();
})->with([
    '/admin/dashboard', '/sales', '/sales/create', '/quotes', '/deliveries', '/customers', '/products', '/categories', '/brands',
    '/price-lists', '/inventarios', '/almacenes', '/transferencias', '/puntos-venta', '/orders', '/suppliers', '/scanner',
    '/asistente-compras', '/chat', '/users', '/roles', '/empresa', '/activity-log', '/settings/profile', '/settings/password',
    '/settings/appearance', '/settings/afip', '/settings/mercadopago', '/settings/telegram',
]);

it('ADM-19 cambia la contraseña de un usuario desde su ficha de edición', function () {
    $this->signIn('admin');
    $target = User::factory()->create(['name' => 'Laura Pérez', 'password' => 'clave-anterior'])->assignRole('admin');

    visit("/users/{$target->id}/edit")
        ->fill('password', 'clave-nueva-1')
        ->fill('password_confirmation', 'clave-nueva-1')
        ->press('[type="submit"]')
        ->assertPathIs('/users')
        ->assertNoJavaScriptErrors();

    expect(Hash::check('clave-nueva-1', $target->fresh()->password))->toBeTrue();
});

it('ADM-26 edita un cliente y ve el cambio en el registro de actividad', function () {
    $this->signIn('admin');
    $customer = $this->createCustomer(['business_name' => 'Ferretería Sur', 'phone' => '111']);
    $customer->update(['phone' => '222']);

    visit('/activity-log')
        ->assertSee('Clientes')
        ->assertSee('Ferretería Sur')
        ->assertSee('Teléfono')
        ->assertSee('111')
        ->assertSee('222')
        ->assertNoJavaScriptErrors();
});

it('ADM-29 el vendedor que no es cliente ve sus ventas en el inicio, sin aviso de cliente', function () {
    $seller = $this->signIn('vendedor');
    $customer = $this->createCustomer(['business_name' => 'Ferretería Sur']);
    $this->createSale($seller, $customer, $this->createProduct(stock: 5), 1, ['payment_amount' => 500]);

    visit('/user/dashboard')
        ->assertSee('Vendido este mes')
        ->assertSee('Por cobrar')
        ->assertSee('Ferretería Sur')
        ->assertDontSee('No hay un cliente vinculado')
        ->assertDontSee('Mi cuenta como cliente')
        ->assertNoJavaScriptErrors();
});
