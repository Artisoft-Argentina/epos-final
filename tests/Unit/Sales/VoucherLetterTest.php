<?php

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Setting;

/**
 * Derivación de la letra de comprobante a partir de la condición IVA del cliente.
 * Lógica pura: no toca base de datos.
 */
function customerWithTaxStatus(?string $taxStatus): Customer
{
    return new Customer(['business_name' => 'Test', 'tax_status' => $taxStatus]);
}

it('VEN-5.2 factura A a responsable inscripto y monotributo por código', function (string $code) {
    expect(Sale::resolveVoucherLetter(customerWithTaxStatus($code)))->toBe('A');
})->with(['RI', 'MO', 'ri', ' RI ']);

it('VEN-5.3 factura B a consumidor final y exento por código', function (string $code) {
    expect(Sale::resolveVoucherLetter(customerWithTaxStatus($code)))->toBe('B');
})->with(['CF', 'EX', 'cf']);

it('VEN-5.2 factura A cuando la condición viene como texto largo', function (string $status) {
    expect(Sale::resolveVoucherLetter(customerWithTaxStatus($status)))->toBe('A');
})->with(['Responsable Inscripto', 'responsable inscripto', 'Monotributo']);

it('VEN-5.3 factura B ante texto largo de consumidor final o exento', function (string $status) {
    expect(Sale::resolveVoucherLetter(customerWithTaxStatus($status)))->toBe('B');
})->with(['Consumidor Final', 'Exento']);

it('VEN-5.4 cae en factura B si no hay cliente o condición IVA', function () {
    expect(Sale::resolveVoucherLetter(null))->toBe('B')
        ->and(Sale::resolveVoucherLetter(customerWithTaxStatus(null)))->toBe('B')
        ->and(Sale::resolveVoucherLetter(customerWithTaxStatus('')))->toBe('B');
});

it('VEN-5.4 cae en factura B ante una condición desconocida', function () {
    expect(Sale::resolveVoucherLetter(customerWithTaxStatus('CUALQUIER COSA')))->toBe('B');
});

it('la condición de la empresa manda sobre la del cliente', function (?string $issuer, string $letter) {
    $setting = new Setting(['tax_status' => $issuer]);

    expect(Sale::resolveVoucherLetter(customerWithTaxStatus('RI'), $setting))->toBe($letter);
})->with([
    ['Monotributo', 'C'],
    ['Exento', 'C'],
    ['Responsable Inscripto', 'A'],
    [null, 'A'],
]);
