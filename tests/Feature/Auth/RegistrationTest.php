<?php

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RoleSeeder;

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
