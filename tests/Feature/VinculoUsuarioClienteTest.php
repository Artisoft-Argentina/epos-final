<?php

use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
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

it('CLI-11 registrarse con el email de un cliente del local no lo vincula hasta verificar el email', function () {
    $existing = $this->createCustomer(['email' => 'ana@example.com', 'business_name' => 'Ana del local']);

    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'password', 'password_confirmation' => 'password']);

    $user = User::query()->where('email', 'ana@example.com')->sole();
    expect(Customer::query()->count())->toBe(1)
        ->and($existing->fresh()->user_id)->toBeNull();

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));

    expect(Customer::query()->count())->toBe(1)
        ->and($existing->fresh()->user_id)->toBe($user->id)
        ->and($existing->fresh()->business_name)->toBe('Ana del local');
});

it('CLI-11 al verificar el email no vincula si hay dos clientes del local con ese email', function () {
    $this->createCustomer(['email' => 'ana@example.com']);
    $this->createCustomer(['email' => 'ana@example.com', 'dni' => '30111223']);
    $user = User::factory()->unverified()->create(['email' => 'ana@example.com'])->assignRole('cliente');

    $this->actingAs($user)->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));

    expect(Customer::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(Customer::query()->whereNull('user_id')->count())->toBe(2);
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

it('CLI-13 crear o editar un cliente con el email de un usuario verificado sin cliente lo vincula', function () {
    $this->signIn('vendedor');
    $verified = User::factory()->create(['email' => 'ana@example.com'])->assignRole('cliente');
    $unverified = User::factory()->unverified()->create(['email' => 'luis@example.com'])->assignRole('cliente');
    $busy = User::factory()->create(['email' => 'busy@example.com'])->assignRole('cliente');
    $this->createCustomer(['email' => 'busy-de-antes@example.com', 'dni' => '30111240', 'user_id' => $busy->id]);

    $form = fn (array $data) => ['business_name' => 'Cliente', 'person_type' => 'fisica', 'tax_status' => 'Consumidor Final', ...$data];
    $this->post(route('customers.store'), $form(['dni' => '30111241', 'email' => 'ana@example.com']))->assertSessionHasNoErrors();
    $this->post(route('customers.store'), $form(['dni' => '30111242', 'email' => 'luis@example.com']))->assertSessionHasNoErrors();
    $this->post(route('customers.store'), $form(['dni' => '30111243', 'email' => 'busy@example.com']))->assertSessionHasNoErrors();
    $edited = $this->createCustomer(['dni' => '30111244']);
    $this->put(route('customers.update', $edited), $form(['dni' => '30111244', 'email' => 'ana@example.com']))->assertSessionHasNoErrors();

    expect(Customer::query()->where('dni', '30111241')->value('user_id'))->toBe($verified->id)
        ->and(Customer::query()->where('dni', '30111242')->value('user_id'))->toBeNull()
        ->and(Customer::query()->where('dni', '30111243')->value('user_id'))->toBeNull()
        ->and($edited->fresh()->user_id)->toBeNull();
});

it('CLI-14 el administrador vincula y desvincula un cliente con un usuario', function () {
    $this->signIn('admin');
    $customer = $this->createCustomer();
    $user = User::factory()->create(['email' => 'ana@example.com'])->assignRole('cliente');

    $this->post(route('customers.link-user', $customer), ['email' => 'ana@example.com'])->assertSessionHas('success');
    expect($customer->fresh()->user_id)->toBe($user->id);

    $this->get(route('customers.show', $customer))->assertInertia(fn ($page) => $page->where('linked_user.email', 'ana@example.com'));

    $this->delete(route('customers.unlink-user', $customer))->assertSessionHas('success');
    expect($customer->fresh()->user_id)->toBeNull();
});

it('CLI-14 no vincula a un usuario inexistente, ocupado ni a un cliente que ya tiene usuario', function () {
    $this->signIn('admin');
    $customer = $this->createCustomer();
    $other = $this->createCustomer(['dni' => '30111250']);
    $busyUser = User::factory()->create(['email' => 'busy@example.com'])->assignRole('cliente');
    $other->update(['user_id' => $busyUser->id]);
    $free = User::factory()->create(['email' => 'free@example.com'])->assignRole('cliente');

    $this->post(route('customers.link-user', $customer), ['email' => 'nadie@example.com'])->assertSessionHasErrors('email');
    $this->post(route('customers.link-user', $customer), ['email' => 'busy@example.com'])->assertSessionHas('error');
    $this->post(route('customers.link-user', $other), ['email' => 'free@example.com'])->assertSessionHas('error');

    expect($customer->fresh()->user_id)->toBeNull()
        ->and($other->fresh()->user_id)->toBe($busyUser->id)
        ->and($free->fresh()->customer)->toBeNull();
});

it('CLI-14 el vendedor no puede vincular ni desvincular', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer();
    $user = User::factory()->create(['email' => 'ana@example.com'])->assignRole('cliente');

    $this->post(route('customers.link-user', $customer), ['email' => 'ana@example.com'])->assertForbidden();
    $this->delete(route('customers.unlink-user', $customer))->assertForbidden();

    expect($customer->fresh()->user_id)->toBeNull();
});

it('CLI-15 el checkout exige el email verificado', function (string $method, string $route) {
    $user = User::factory()->unverified()->create()->assignRole('cliente');

    $this->actingAs($user)->{$method}(route($route))->assertRedirect(route('verification.notice'));
})->with([
    'checkout' => ['get', 'checkout.index'],
    'pago' => ['post', 'checkout.payment'],
]);

it('CLI-17 busca usuarios de la tienda sin cliente por nombre o email parcial', function () {
    $this->signIn('admin');
    User::factory()->create(['name' => 'Marta Gómez', 'email' => 'marta@example.com'])->assignRole('cliente');
    User::factory()->create(['name' => 'Pedro Ruiz', 'email' => 'pedro.gomez@example.com'])->assignRole('cliente');
    User::factory()->create(['name' => 'Luis Sosa', 'email' => 'luis@example.com'])->assignRole('cliente');

    $emails = fn (string $term) => collect($this->getJson(route('customers.search-users', ['q' => $term]))->assertOk()->json())->pluck('email')->sort()->values()->all();

    expect($emails('gómez'))->toBe(['marta@example.com'])
        ->and($emails('gomez'))->toBe(['pedro.gomez@example.com'])
        ->and($emails('LUIS'))->toBe(['luis@example.com'])
        ->and($emails('example'))->toHaveCount(3)
        ->and($emails('zzz'))->toBe([]);
});

it('CLI-17 la búsqueda deja afuera a los usuarios ya vinculados y al personal del local', function () {
    $this->signIn('admin');
    $linked = User::factory()->create(['name' => 'Ana Vinculada', 'email' => 'ana@example.com'])->assignRole('cliente');
    $this->createCustomer(['user_id' => $linked->id]);
    User::factory()->create(['name' => 'Ana Vendedora', 'email' => 'ana.v@example.com'])->assignRole('vendedor');
    User::factory()->create(['name' => 'Ana Libre', 'email' => 'ana.libre@example.com'])->assignRole('cliente');

    $found = $this->getJson(route('customers.search-users', ['q' => 'ana']))->assertOk()->json();

    expect(collect($found)->pluck('email')->all())->toBe(['ana.libre@example.com'])
        ->and(array_keys($found[0]))->toBe(['id', 'name', 'email']);
});

it('CLI-17 la búsqueda pide al menos dos letras, devuelve pocos resultados y es solo del administrador', function () {
    $this->signIn('admin');
    User::factory()->count(12)->create(['name' => 'Carlos Pérez'])->each->assignRole('cliente');

    $this->getJson(route('customers.search-users', ['q' => 'c']))->assertOk()->assertExactJson([]);
    $this->getJson(route('customers.search-users'))->assertOk()->assertExactJson([]);
    expect($this->getJson(route('customers.search-users', ['q' => 'carlos']))->json())->toHaveCount(8);

    $this->signIn('vendedor');
    $this->getJson(route('customers.search-users', ['q' => 'carlos']))->assertForbidden();
});
