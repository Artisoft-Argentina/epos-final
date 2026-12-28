<?php

use App\Exports\AccountStatementExport;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

/** Un cliente con una venta cobrada en parte y otra cancelada. */
function statementScenario(): array
{
    $seller = test()->signIn('vendedor');
    $customer = test()->createCustomer();
    $product = test()->createProduct(20);
    test()->createSale($seller, $customer, $product, 2, ['payment_amount' => 1000]);
    $cancelled = test()->createSale($seller, $customer, $product, 1, ['payment_amount' => 500]);
    test()->patch(route('sales.cancel', $cancelled))->assertRedirect();

    return [$seller, $customer];
}

it('CLI-06 el Excel dice lo mismo que la pantalla', function () {
    [, $customer] = statementScenario();
    Excel::fake();

    $screen = AssertableInertia::fromTestResponse($this->get(route('customers.show', $customer)))->toArray()['props'];
    $this->get(route('customers.export-excel', $customer))->assertOk();

    Excel::assertDownloaded('estado-cuenta-ferreteria-sur.xlsx', function (AccountStatementExport $export) use ($screen) {
        $rows = collect($export->array());
        $money = fn (float $v) => '$'.number_format($v, 2);

        return $rows->contains(['Total Compras:', $money($screen['summary']['total_sales'])])
            && $rows->contains(['Saldo Pendiente:', $money($screen['summary']['balance_due'])])
            && $rows->where(0, '!=', '')->count() > 0
            && $rows->last()[4] === $money(end($screen['movements'])['balance'] ?? 0)
            && $export->columnWidths()['B'] === 34
            && array_key_exists(1, $export->styles(new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet));
    });
    expect($screen['summary']['total_sales'])->toEqual(3000)
        ->and($screen['summary']['balance_due'])->toEqual(2000);
});

it('CLI-06 la pantalla y el Excel dejan afuera la venta cancelada del saldo', function () {
    [, $customer] = statementScenario();

    $summary = AssertableInertia::fromTestResponse($this->get(route('customers.show', $customer)))->toArray()['props']['summary'];

    expect($summary['total_sales'])->toEqual(3000)
        ->and($summary['total_paid'])->toEqual(1000)
        ->and($summary['balance_due'])->toEqual(2000);
});

it('CLI-06 baja el PDF del estado de cuenta', function () {
    [, $customer] = statementScenario();

    $this->get(route('customers.export-pdf', $customer))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('estado-cuenta-ferreteria-sur.pdf');
});

it('CLI-06 el nombre del archivo no se rompe con barras ni comillas en el nombre del cliente', function () {
    $this->signIn('vendedor');
    $customer = $this->createCustomer(['business_name' => 'Ferretería "Sur"/Norte']);

    $response = $this->get(route('customers.export-pdf', $customer))->assertOk();

    $response->assertDownload('estado-cuenta-ferreteria-surnorte.pdf');
});

it('CLI-06 un cliente no puede exportar estados de cuenta', function () {
    $customer = $this->createCustomer();
    $this->signIn('cliente');

    $this->get(route('customers.export-pdf', $customer))->assertForbidden();
    $this->get(route('customers.export-excel', $customer))->assertForbidden();
});

it('CLI-08 el cliente cambia sus datos y se actualizan en su usuario y su ficha', function () {
    $user = $this->signIn('cliente');
    $mine = $this->createCustomer(['email' => $user->email, 'user_id' => $user->id, 'business_name' => 'Antes']);
    $other = $this->createCustomer(['email' => 'otro@example.com', 'business_name' => 'Otro Cliente', 'tax_id' => '30711111119']);

    $this->put(route('client.profile.update'), ['name' => 'Después', 'phone' => '351555', 'address' => 'Calle 2'])
        ->assertSessionHas('success');

    expect($user->refresh()->name)->toBe('Después')
        ->and($mine->refresh()->only('business_name', 'phone', 'address'))->toBe(['business_name' => 'Después', 'phone' => '351555', 'address' => 'Calle 2'])
        ->and($other->refresh()->business_name)->toBe('Otro Cliente');
});

it('CLI-08 sin ficha de cliente solo cambia el usuario', function () {
    $user = $this->signIn('cliente');

    $this->put(route('client.profile.update'), ['name' => 'Nuevo Nombre'])->assertSessionHas('success');

    expect($user->refresh()->name)->toBe('Nuevo Nombre')->and(Customer::query()->count())->toBe(0);
});

it('CLI-08 exige un nombre y no cambia nada si falta', function () {
    $user = $this->signIn('cliente');
    $mine = $this->createCustomer(['email' => $user->email, 'user_id' => $user->id, 'business_name' => 'Antes']);
    $name = $user->name;

    $this->put(route('client.profile.update'), ['name' => '', 'phone' => '1'])->assertSessionHasErrors('name');

    expect($user->refresh()->name)->toBe($name)->and($mine->refresh()->business_name)->toBe('Antes');
});

it('CLI-08 la pantalla muestra solo la ficha del propio cliente', function () {
    $user = $this->signIn('cliente');
    $this->createCustomer(['email' => $user->email, 'user_id' => $user->id, 'business_name' => 'Mi ficha']);
    $this->createCustomer(['email' => 'otro@example.com', 'business_name' => 'Ajena', 'tax_id' => '30711111119']);

    $props = AssertableInertia::fromTestResponse($this->get(route('client.profile')))->toArray()['props'];

    expect($props['cliente']['business_name'])->toBe('Mi ficha');
});

it('CLI-08 el vendedor no entra al perfil de cliente', function () {
    $this->signIn('vendedor');

    $this->get(route('client.profile'))->assertForbidden();
    $this->put(route('client.profile.update'), ['name' => 'X'])->assertForbidden();
});

it('VEN-4.4 el PDF trae los mismos importes que la pantalla', function () {
    [, $customer] = statementScenario();
    $screen = AssertableInertia::fromTestResponse($this->get(route('customers.show', $customer)))->toArray()['props'];
    $sent = null;
    $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('download')->once()->andReturn(response('pdf'));
    PDF::shouldReceive('loadView')->once()->with('pdf.estado-cuenta', Mockery::on(function (array $data) use (&$sent) {
        $sent = $data;

        return true;
    }))->andReturn($pdf);

    $this->get(route('customers.export-pdf', $customer))->assertOk();

    $html = view('pdf.estado-cuenta', $sent)->render();
    $money = fn (float $v) => '$'.number_format($v, 2);
    $summary = $screen['summary'];
    expect($summary['balance_due'])->toEqual(2000)
        ->and($summary['credit'])->toEqual(500)
        ->and($html)->toContain($money($summary['total_sales']))
        ->toContain($money($summary['total_paid']))
        ->toContain($money($summary['balance_due']))
        ->toContain($money($summary['credit']))
        ->toContain($money(end($screen['movements'])['balance']));
});

it('VEN-4.5 el Excel trae los mismos importes que la pantalla, con la cancelada compensada', function () {
    [, $customer] = statementScenario();
    Excel::fake();
    $screen = AssertableInertia::fromTestResponse($this->get(route('customers.show', $customer)))->toArray()['props'];

    $this->get(route('customers.export-excel', $customer))->assertOk();

    Excel::assertDownloaded('estado-cuenta-ferreteria-sur.xlsx', function (AccountStatementExport $export) use ($screen) {
        $rows = collect($export->array());
        $money = fn (float $v) => '$'.number_format($v, 2);
        $summary = $screen['summary'];

        return $rows->contains(['Total Compras:', $money($summary['total_sales'])])
            && $rows->contains(['Total Pagado:', $money($summary['total_paid'])])
            && $rows->contains(['Saldo Pendiente:', $money($summary['balance_due'])])
            && $rows->last()[4] === $money(end($screen['movements'])['balance']);
    });
    expect(end($screen['movements'])['balance'])->toEqual($screen['summary']['balance_due']);
});
