<?php

use App\Models\User;

it('ACC-01 entra al panel que le corresponde según el rol', function (string $role, string $path) {
    $user = User::factory()->create()->assignRole($role);

    visit('/login')
        ->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Iniciar Sesión')
        ->assertPathIs($path)
        ->assertNoJavaScriptErrors();
})->with([
    'superadmin' => ['superadmin', '/admin/dashboard'],
    'admin' => ['admin', '/admin/dashboard'],
    'vendedor' => ['vendedor', '/user/dashboard'],
    'cliente' => ['cliente', '/client/dashboard'],
]);

it('ACC-02 rechaza una contraseña incorrecta', function () {
    $user = User::factory()->create()->assignRole('admin');

    visit('/login')
        ->fill('email', $user->email)
        ->fill('password', 'incorrecta')
        ->press('Iniciar Sesión')
        ->assertSee('Las credenciales ingresadas no coinciden')
        ->assertPathIs('/login');
});

it('ACC-03 no deja entrar a pantallas de otro rol', function (string $role, string $path) {
    $this->signIn($role);

    visit($path)->assertSee('403');
})->with([
    'vendedor a usuarios' => ['vendedor', '/users'],
    'vendedor a la configuración de ARCA' => ['vendedor', '/settings/afip'],
    'cliente a ventas' => ['cliente', '/sales'],
    'cliente al panel' => ['cliente', '/admin/dashboard'],
]);

it('ACC-04 pide confirmar el email a quien se registra en la tienda', function () {
    visit('/register')
        ->fill('name', 'Ana Gómez')
        ->fill('email', 'ana@example.com')
        ->fill('password', 'Clave-segura-9')
        ->fill('password_confirmation', 'Clave-segura-9')
        ->press('Crear cuenta')
        ->assertDontSee('Crear cuenta')
        ->navigate('/my-purchases')
        ->assertPathIs('/verify-email');

    expect(User::query()->where('email', 'ana@example.com')->sole()->hasVerifiedEmail())->toBeFalse();
});
