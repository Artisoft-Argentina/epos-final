<?php

use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->signIn('admin');
});

/** @return array<string, mixed> */
function supplierData(array $overrides = []): array
{
    return ['business_name' => 'Distribuidora Norte', 'tax_id' => '30711111119', 'address' => 'Calle 1', 'phone' => '351555', ...$overrides];
}

it('COM-04 crea un proveedor y lo lista', function () {
    $this->post(route('suppliers.store'), supplierData(['email' => 'norte@example.com']))->assertRedirect(route('suppliers.index'));

    expect(Supplier::query()->sole()->business_name)->toBe('Distribuidora Norte');
});

it('COM-04 no crea un proveedor con datos faltantes o un email inválido', function (array $overrides, string $field) {
    $this->post(route('suppliers.store'), supplierData($overrides))->assertSessionHasErrors($field);

    expect(Supplier::query()->count())->toBe(0);
})->with([
    'sin nombre' => [['business_name' => ''], 'business_name'],
    'sin CUIT' => [['tax_id' => ''], 'tax_id'],
    'sin dirección' => [['address' => ''], 'address'],
    'sin teléfono' => [['phone' => ''], 'phone'],
    'email inválido' => [['email' => 'x'], 'email'],
]);

it('COM-04 edita un proveedor y no deja datos incompletos', function () {
    $supplier = Supplier::query()->create(supplierData());

    $this->put(route('suppliers.update', $supplier), supplierData(['business_name' => 'Nuevo']))->assertRedirect(route('suppliers.index'));
    expect($supplier->fresh()->business_name)->toBe('Nuevo');

    $this->put(route('suppliers.update', $supplier), supplierData(['business_name' => '']))->assertSessionHasErrors('business_name');
    expect($supplier->fresh()->business_name)->toBe('Nuevo');
});

it('COM-04 elimina un proveedor', function () {
    $supplier = Supplier::query()->create(supplierData());

    $this->delete(route('suppliers.destroy', $supplier))->assertRedirect(route('suppliers.index'));

    expect(Supplier::query()->count())->toBe(0);
});

it('COM-04 el vendedor no administra proveedores', function () {
    $this->signIn('vendedor');

    $this->post(route('suppliers.store'), supplierData())->assertForbidden();
});
