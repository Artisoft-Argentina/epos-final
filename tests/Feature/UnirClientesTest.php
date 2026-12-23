<?php

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

/** Dos clientes del mismo comercio: el que se conserva y el duplicado, cada uno con una venta de $1.500. */
function duplicatedCustomers(User $seller): array
{
    $product = test()->createProduct(stock: 20);
    $keep = test()->createCustomer(['business_name' => 'Ferretería Sur', 'dni' => null, 'credit' => 100]);
    $duplicate = test()->createCustomer([
        'business_name' => 'Ferreteria Sur SRL', 'dni' => '30111222', 'phone' => '1144445555', 'credit' => 50, 'email' => 'sur@example.com',
    ]);
    test()->createSale($seller, $keep, $product, 1, ['auto_delivery' => false]);
    test()->createSale($seller, $duplicate, $product, 1, ['auto_delivery' => false]);

    return [$keep, $duplicate];
}

it('CLI-19 pasa las ventas, los presupuestos y el crédito del duplicado al cliente que se conserva', function () {
    $admin = $this->signIn('admin');
    [$keep, $duplicate] = duplicatedCustomers($admin);
    $cancelled = $this->createSale($admin, $duplicate, $this->createProduct(), 1, ['auto_delivery' => false]);
    $cancelled->update(['payment_status' => PaymentStatus::Cancelled]);
    Quote::query()->create([
        'pos_number' => 1, 'voucher_letter' => 'P', 'quote_number' => 1, 'tax_id' => '', 'date' => now(), 'discount' => 0,
        'surcharge' => 0, 'subtotal' => 1500, 'total' => 1500, 'customer_id' => $duplicate->id, 'user_id' => $admin->id,
    ]);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])
        ->assertRedirect(route('customers.show', $keep))
        ->assertSessionHas('success');

    $keep->refresh();
    expect($keep->sales()->count())->toBe(3)
        ->and($keep->quotes()->count())->toBe(1)
        ->and((float) $keep->credit)->toBe(150.0)
        ->and($keep->dni)->toBe('30111222')
        ->and($keep->phone)->toBe('1144445555')
        ->and($keep->email)->toBe('sur@example.com')
        ->and($keep->business_name)->toBe('Ferretería Sur')
        ->and(Customer::query()->find($duplicate->id))->toBeNull();

    $this->get(route('customers.show', $keep))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('summary.total_sales', 3000)
        ->where('summary.balance_due', 3000));
});

it('CLI-19 el cliente que se conserva no pierde los datos que ya tenía', function () {
    $admin = $this->signIn('admin');
    $keep = $this->createCustomer(['business_name' => 'Uno', 'dni' => '111', 'phone' => '1']);
    $duplicate = $this->createCustomer(['business_name' => 'Dos', 'dni' => '222', 'phone' => '2']);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])->assertRedirect();

    expect($keep->fresh())->dni->toBe('111')->phone->toBe('1');
});

it('CLI-20 rechaza unir un cliente consigo mismo o uno que no existe', function (?string $duplicate) {
    $this->signIn('admin');
    $keep = $this->createCustomer();

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate ?? $keep->id])
        ->assertSessionHasErrors('duplicate_id');

    expect(Customer::query()->count())->toBe(1);
})->with([
    'sí mismo' => [null],
    'inexistente' => ['00000000-0000-0000-0000-000000000000'],
]);

it('CLI-20 rechaza unir dos clientes que ya tienen cada uno su usuario de la tienda', function () {
    $this->signIn('admin');
    $keep = $this->createCustomer(['user_id' => User::factory()->create()->id]);
    $duplicate = $this->createCustomer(['business_name' => 'Otro', 'user_id' => User::factory()->create()->id]);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(Customer::query()->count())->toBe(2);
});

it('CLI-20 el cliente que se conserva hereda el usuario del duplicado', function () {
    $this->signIn('admin');
    $user = User::factory()->create();
    $keep = $this->createCustomer();
    $duplicate = $this->createCustomer(['business_name' => 'Otro', 'user_id' => $user->id]);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])->assertSessionHas('success');

    expect($keep->fresh()->user_id)->toBe($user->id)
        ->and(Customer::query()->find($duplicate->id))->toBeNull();
});

it('CLI-20 un cliente ya unido no se puede unir otra vez', function () {
    $this->signIn('admin');
    $keep = $this->createCustomer();
    $duplicate = $this->createCustomer(['business_name' => 'Otro']);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])->assertSessionHas('success');
    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])->assertSessionHasErrors('duplicate_id');
});

it('CLI-20 el vendedor no puede unir clientes', function () {
    $this->signIn('vendedor');
    $keep = $this->createCustomer();
    $duplicate = $this->createCustomer(['business_name' => 'Otro']);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])->assertForbidden();

    expect(Customer::query()->count())->toBe(2);
});

it('CLI-21 busca al duplicado por nombre, documento o email sin ofrecer al mismo cliente', function () {
    $this->signIn('admin');
    $keep = $this->createCustomer(['business_name' => 'Ferretería Sur', 'dni' => '30111222']);
    $this->createCustomer(['business_name' => 'Ferretería Sur SRL', 'dni' => '99887766', 'email' => 'sur@example.com']);
    $this->createCustomer(['business_name' => 'Panadería Norte', 'dni' => '11111111']);

    $names = fn (string $term) => collect($this->getJson(route('customers.search-duplicates', ['q' => $term, 'except' => $keep->id]))
        ->assertOk()->json())->pluck('business_name')->all();

    expect($names('ferret'))->toBe(['Ferretería Sur SRL'])
        ->and($names('99887766'))->toBe(['Ferretería Sur SRL'])
        ->and($names('sur@example'))->toBe(['Ferretería Sur SRL'])
        ->and($names('f'))->toBe([]);
});

it('CLI-21 el vendedor no puede buscar duplicados', function () {
    $this->signIn('vendedor');

    $this->getJson(route('customers.search-duplicates', ['q' => 'ferret']))->assertForbidden();
});
