<?php

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->payload = [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ];
});

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', $this->payload);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    expect(User::sole()->hasRole('cliente'))->toBeTrue();
    expect(Customer::sole())
        ->business_name->toBe('Test User')
        ->email->toBe('test@example.com');
});

test('registering does not duplicate an existing customer', function () {
    Customer::create(['business_name' => 'Ya existía', 'email' => 'test@example.com', 'tax_status' => 'CF']);

    $this->post('/register', $this->payload);

    $this->assertAuthenticated();
    expect(Customer::sole()->business_name)->toBe('Ya existía');
});

test('a registered customer sees no data until the email is verified', function (string $method, string $url) {
    Notification::fake();
    $customer = Customer::create(['business_name' => 'Ya existía', 'email' => 'test@example.com', 'phone' => '111', 'tax_status' => 'CF']);

    $this->post('/register', $this->payload);
    $user = User::sole();
    Notification::assertSentTo($user, VerifyEmail::class);

    $this->{$method}($url, ['name' => 'Otro nombre', 'phone' => '999'])->assertRedirect(route('verification.notice'));
    expect($customer->fresh())->business_name->toBe('Ya existía')->phone->toBe('111');

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
    $this->{$method}($url, ['name' => 'Otro nombre', 'phone' => '999'])->assertSessionHasNoErrors();
    expect($customer->fresh()->phone)->toBe($method === 'put' ? '999' : '111');
})->with([
    'compras' => ['get', '/my-purchases'],
    'panel' => ['get', '/client/dashboard'],
    'perfil' => ['get', '/client/profile'],
    'editar perfil' => ['put', '/client/profile'],
]);

test('ACC-08 cambiar el email obliga a confirmarlo de nuevo', function () {
    Customer::create(['business_name' => 'Otra persona', 'email' => 'otra@example.com', 'tax_status' => 'CF']);
    $this->actingAs(User::factory()->create()->assignRole('cliente'));
    $this->get('/my-purchases')->assertOk();

    $this->patch('/settings/profile', ['name' => 'Yo', 'email' => 'otra@example.com'])->assertSessionHasNoErrors();

    $this->get('/my-purchases')->assertRedirect(route('verification.notice'));
});

test('employees are not asked to verify their email', function () {
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'));

    $this->get('/dashboard')->assertRedirect(route('admin.dashboard'));
});

test('a customer created by an administrator is already verified', function () {
    $this->actingAs(User::factory()->create()->assignRole('superadmin'))->post('/users', [
        'name' => 'Cliente', 'email' => 'cliente@example.com', 'password' => 'password',
        'role_id' => Role::findByName('cliente')->id,
    ])->assertRedirect(route('users.index'));

    expect(User::firstWhere('email', 'cliente@example.com')->hasVerifiedEmail())->toBeTrue();
});

test('registration works even if the email cannot be sent', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

    $this->post('/register', $this->payload)->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});
