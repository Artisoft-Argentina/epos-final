<?php

use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
    $this->product = $this->createProduct(10, 1500);
});

/** @return array<string, mixed> */
function customerData(array $overrides = []): array
{
    return [
        'business_name' => 'Juan Pérez', 'person_type' => 'fisica', 'dni' => '28111222',
        'tax_status' => 'Consumidor Final', ...$overrides,
    ];
}

/** @return array<string, mixed> */
function saleFor(Customer $customer): array
{
    return [
        'customer_id' => $customer->id,
        'items' => [['product_id' => test()->product->id, 'quantity' => 1, 'price' => 1500]],
        'price_list_id' => PriceList::query()->value('id'),
        'payment_method' => 'efectivo', 'payment_amount' => 1500,
        'auto_payment' => true, 'auto_delivery' => true,
    ];
}

it('CLI-03 no guarda un cliente al que le faltan datos y marca cuáles', function (array $overrides, string $field) {
    $this->signIn('vendedor');

    $this->post(route('customers.store'), customerData($overrides))->assertSessionHasErrors($field);

    expect(Customer::query()->count())->toBe(0);
})->with([
    'sin nombre' => [['business_name' => ''], 'business_name'],
    'sin condición IVA' => [['tax_status' => ''], 'tax_status'],
    'persona física sin DNI' => [['dni' => ''], 'dni'],
    'persona jurídica sin CUIT' => [['person_type' => 'juridica', 'dni' => null, 'tax_id' => ''], 'tax_id'],
    'email inválido' => [['email' => 'no-es-un-mail'], 'email'],
    'tipo de persona inválido' => [['person_type' => 'otra'], 'person_type'],
]);

it('CLI-03 el alta no deja fijar el crédito del cliente', function () {
    $this->signIn('vendedor');

    $this->post(route('customers.store'), customerData(['credit' => 99999]))->assertRedirect(route('customers.index'));

    expect((float) Customer::query()->sole()->credit)->toBe(0.0);
});

it('CLI-04 editar un cliente guarda los datos y no toca su crédito', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer(['credit' => 500]);

    $this->put(route('customers.update', $customer), customerData(['business_name' => 'Nuevo Nombre', 'credit' => 99999]))
        ->assertRedirect(route('customers.index'));

    $customer->refresh();
    expect($customer->business_name)->toBe('Nuevo Nombre')->and((float) $customer->credit)->toBe(500.0);
});

it('CLI-04 editar con datos incompletos no cambia nada', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer();

    $this->put(route('customers.update', $customer), customerData(['business_name' => '']))->assertSessionHasErrors('business_name');

    expect($customer->refresh()->business_name)->toBe('Ferretería Sur');
});

it('CLI-04 la venta siguiente usa la condición IVA nueva del cliente', function () {
    $this->signIn('admin');
    $customer = $this->createCustomer(['tax_status' => 'Consumidor Final']);

    $this->put(route('customers.update', $customer), customerData(['tax_status' => 'Responsable Inscripto', 'person_type' => 'juridica', 'tax_id' => '30711111119', 'dni' => null]))
        ->assertRedirect();
    $this->post(route('sales.store'), saleFor($customer->refresh()));

    expect(Sale::query()->latest('created_at')->first()->customer->tax_status)->toBe('Responsable Inscripto');
});

it('CLI-05 desactivar y reactivar un cliente', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer();

    $this->patch(route('customers.toggle-active', $customer))->assertSessionHas('success', 'Cliente desactivado.');
    expect($customer->refresh()->active)->toBeFalse();

    $this->patch(route('customers.toggle-active', $customer))->assertSessionHas('success', 'Cliente activado.');
    expect($customer->refresh()->active)->toBeTrue();
});

it('CLI-05 el POS ofrece solo clientes activos', function () {
    $this->signIn('vendedor');
    $this->createCustomer(['business_name' => 'Activo']);
    $this->createCustomer(['business_name' => 'Inactivo', 'active' => false]);

    $props = AssertableInertia::fromTestResponse($this->get(route('sales.create'))->assertOk())->toArray()['props'];

    expect(collect($props['customers'])->pluck('business_name')->all())->toBe(['Activo']);
});

it('CLI-05 no se puede vender a un cliente inactivo', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer(['active' => false]);

    $this->post(route('sales.store'), saleFor($customer))->assertSessionHasErrors('customer_id');

    expect(Sale::query()->count())->toBe(0)->and($this->stockOf($this->product))->toBe(10);
});

it('CLI-05 no se puede hacer un presupuesto a un cliente inactivo', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer(['active' => false]);

    $this->post(route('quotes.store'), [
        'customer_id' => $customer->id,
        'articulos' => [['articulo_id' => $this->product->id, 'cantidad' => 1, 'precio' => 1500]],
    ])->assertSessionHasErrors('customer_id');
});

it('CLI-09 no da de alta un cliente con un DNI o CUIT que ya tiene otro', function (array $existing, array $new, string $field) {
    $this->signIn('vendedor');
    $this->createCustomer($existing);

    $this->post(route('customers.store'), customerData($new))->assertSessionHasErrors($field);

    expect(Customer::query()->count())->toBe(1);
})->with([
    'mismo DNI' => [['dni' => '28111222'], ['dni' => '28111222'], 'dni'],
    'mismo CUIT' => [['person_type' => 'juridica', 'dni' => null, 'tax_id' => '30711222334'], ['person_type' => 'juridica', 'dni' => null, 'tax_id' => '30711222334'], 'tax_id'],
]);

it('CLI-09 deja guardar un cliente sin cambiar su propio DNI y no lo deja pisar el de otro', function () {
    $this->signIn('vendedor');
    $first = $this->createCustomer(['dni' => '28111222']);
    $second = $this->createCustomer(['business_name' => 'Otro', 'dni' => '30999888']);

    $this->put(route('customers.update', $first), customerData(['business_name' => 'Renombrado']))->assertRedirect(route('customers.index'));
    $this->put(route('customers.update', $second), customerData(['business_name' => 'Otro', 'dni' => '28111222']))->assertSessionHasErrors('dni');

    expect($first->fresh()->business_name)->toBe('Renombrado')
        ->and($second->fresh()->dni)->toBe('30999888');
});

it('CLI-09 permite reutilizar el DNI de un cliente eliminado y no exige DNI o CUIT vacíos distintos', function () {
    $this->signIn('vendedor');
    $this->createCustomer(['dni' => '28111222'])->delete();
    $this->createCustomer(['business_name' => 'Sin CUIT', 'dni' => '11111111']);

    $this->post(route('customers.store'), customerData())->assertSessionHasNoErrors();
    $this->post(route('customers.store'), customerData(['business_name' => 'Jurídica', 'person_type' => 'juridica', 'dni' => null, 'tax_id' => '30711222334']))->assertSessionHasNoErrors();

    expect(Customer::query()->count())->toBe(3);
});

it('CLI-16 rechaza una condición IVA que no es una de las conocidas', function (string $status) {
    $this->signIn('vendedor');
    $customer = $this->createCustomer();

    $this->post(route('customers.store'), customerData(['dni' => '29111222', 'tax_status' => $status]))->assertSessionHasErrors('tax_status');
    $this->put(route('customers.update', $customer), customerData(['tax_status' => $status]))->assertSessionHasErrors('tax_status');

    expect(Customer::query()->count())->toBe(1)
        ->and($customer->fresh()->tax_status)->toBe('Consumidor Final');
})->with(['Responsable inscripto mal escrito' => 'Resp Inscripto', 'texto libre' => 'cualquiera', 'letra de factura' => 'A']);

it('CLI-16 acepta las cuatro condiciones IVA y los códigos cortos que ya hay guardados', function (string $status) {
    $this->signIn('vendedor');

    $this->post(route('customers.store'), customerData(['tax_status' => $status]))->assertSessionHasNoErrors();

    expect(Customer::query()->where('tax_status', $status)->count())->toBe(1);
})->with(['Responsable Inscripto', 'Monotributo', 'Exento', 'Consumidor Final', 'RI', 'MO', 'EX', 'CF']);
