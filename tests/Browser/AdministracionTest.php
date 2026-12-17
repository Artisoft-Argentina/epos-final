<?php

use App\Models\User;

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
