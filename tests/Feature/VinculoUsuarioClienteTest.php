<?php

use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

it('CLI-10 el cliente sigue viendo sus compras después de cambiar el email de su usuario', function () {
    $seller = $this->signIn('vendedor');
    $user = User::factory()->create(['email' => 'cliente@example.com'])->assignRole('cliente');
    $customer = $this->createCustomer(['email' => 'cliente@example.com', 'user_id' => $user->id]);
    $this->createSale($seller, $customer, $this->createProduct(), 1, ['auto_delivery' => false]);

    $user->update(['email' => 'nuevo@example.com', 'email_verified_at' => now()]);
    $this->actingAs($user->fresh());

    $this->get(route('user.purchases'))->assertInertia(fn ($page) => $page->has('sales', 1));
    expect($customer->fresh()->email)->toBe('cliente@example.com')
        ->and($user->fresh()->customer->is($customer))->toBeTrue();
});

it('CLI-10 un usuario sin cliente vinculado no ve las compras de quien tiene su mismo email', function () {
    $seller = $this->signIn('vendedor');
    $customer = $this->createCustomer(['email' => 'ajeno@example.com']);
    $this->createSale($seller, $customer, $this->createProduct(), 1, ['auto_delivery' => false]);
    $stranger = User::factory()->create(['email' => 'ajeno@example.com'])->assignRole('cliente');

    $this->actingAs($stranger)->get(route('user.purchases'))->assertInertia(fn ($page) => $page->has('sales', 0));
});

it('CLI-11 registrarse en la tienda crea un cliente vinculado al usuario', function () {
    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'password', 'password_confirmation' => 'password']);

    $user = User::query()->where('email', 'ana@example.com')->sole();
    expect(Customer::query()->sole()->user_id)->toBe($user->id);
});

it('CLI-11 registrarse con el email de un cliente del local lo vincula sin duplicarlo', function () {
    $existing = $this->createCustomer(['email' => 'ana@example.com', 'business_name' => 'Ana del local']);

    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'password', 'password_confirmation' => 'password']);

    $user = User::query()->where('email', 'ana@example.com')->sole();
    expect(Customer::query()->count())->toBe(1)
        ->and($existing->fresh()->user_id)->toBe($user->id)
        ->and($existing->fresh()->business_name)->toBe('Ana del local');
});

it('CLI-11 no le saca a otro usuario el cliente que ya tiene vinculado', function () {
    $owner = User::factory()->create(['email' => 'viejo@example.com'])->assignRole('cliente');
    $customer = $this->createCustomer(['email' => 'compartido@example.com', 'user_id' => $owner->id]);
    $newcomer = User::factory()->create(['email' => 'compartido@example.com'])->assignRole('cliente');

    $linked = app(CustomerLinkService::class)->linkOrCreateFor($newcomer);

    expect($linked->is($customer))->toBeFalse()
        ->and($customer->fresh()->user_id)->toBe($owner->id)
        ->and($linked->user_id)->toBe($newcomer->id);
});

it('CLI-12 vincula solo los usuarios y clientes que coinciden sin ambigüedad', function () {
    $single = User::factory()->create(['email' => 'uno@example.com']);
    $upper = User::factory()->create(['email' => 'dos@example.com']);
    $ambiguousUser = User::factory()->create(['email' => 'tres@example.com']);
    $noCustomer = User::factory()->create(['email' => 'cuatro@example.com']);
    $taken = User::factory()->create(['email' => 'cinco@example.com']);
    $c1 = $this->createCustomer(['email' => 'uno@example.com']);
    $c2 = $this->createCustomer(['email' => ' DOS@Example.com ', 'dni' => '30111223']);
    $c3a = $this->createCustomer(['email' => 'tres@example.com', 'dni' => '30111224']);
    $c3b = $this->createCustomer(['email' => 'tres@example.com', 'dni' => '30111225']);
    $other = User::factory()->create(['email' => 'otro@example.com']);
    $c5 = $this->createCustomer(['email' => 'cinco@example.com', 'dni' => '30111226', 'user_id' => $other->id]);

    $linked = app(CustomerLinkService::class)->backfill();

    expect($linked)->toBe(2)
        ->and($c1->fresh()->user_id)->toBe($single->id)
        ->and($c2->fresh()->user_id)->toBe($upper->id)
        ->and($c3a->fresh()->user_id)->toBeNull()
        ->and($c3b->fresh()->user_id)->toBeNull()
        ->and($c5->fresh()->user_id)->toBe($other->id)
        ->and($noCustomer->fresh()->customer)->toBeNull()
        ->and($taken->fresh()->customer)->toBeNull()
        ->and($ambiguousUser->fresh()->customer)->toBeNull();
});
