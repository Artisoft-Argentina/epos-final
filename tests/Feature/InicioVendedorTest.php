<?php

use App\Models\Delivery;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsBusiness;

/*
 * Casos de docs/casos-prueba/administracion.md: el inicio del vendedor muestra lo que vendió él,
 * no lo de otro vendedor, y no confunde sus ventas con sus compras como cliente.
 */

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct(stock: 20);
});

it('ADM-27 resume lo vendido este mes sin las canceladas, lo por cobrar y las entregas pendientes', function () {
    $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500]);
    $this->createSale($this->seller, $this->customer, $this->product, 2, ['payment_amount' => 3000]);
    $cancelled = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 0]);
    $this->patch(route('sales.cancel', $cancelled))->assertRedirect(route('sales.index'));

    $this->get(route('user.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('ventas.vendido_mes', 4500)
        ->where('ventas.cantidad_mes', 2)
        ->where('ventas.por_cobrar', 1000)
        ->where('ventas.entregas_pendientes', Delivery::query()->pending()->whereHas('sale', fn ($q) => $q->notCancelled())->count()));
});

it('ADM-27 no suma las ventas de otro vendedor ni las de otro mes', function () {
    $other = User::factory()->create(['point_of_sale_id' => $this->seller->point_of_sale_id])->assignRole('vendedor');
    $this->createSale($other, $this->customer, $this->product, 3, ['payment_amount' => 0]);
    $old = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1500]);
    Sale::query()->whereKey($old->id)->update(['date' => now()->subMonths(2)->toDateString()]);
    $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1500]);

    $this->get(route('user.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('ventas.vendido_mes', 1500)
        ->where('ventas.cantidad_mes', 1)
        ->where('ventas.por_cobrar', 0)
        ->has('ventas.ultimas', 2));
});

it('ADM-28 lista las 5 últimas ventas, con la cancelada marcada, y solo las propias', function () {
    $other = User::factory()->create(['point_of_sale_id' => $this->seller->point_of_sale_id])->assignRole('vendedor');
    $this->createSale($other, $this->customer, $this->product);
    foreach (range(1, 6) as $i) {
        $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1500]);
    }
    $cancelled = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 0]);
    $this->patch(route('sales.cancel', $cancelled))->assertRedirect(route('sales.index'));
    Sale::query()->whereKey($cancelled->id)->update(['created_at' => now()->addMinute()]);

    $this->get(route('user.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('ventas.ultimas', 5)
        ->where('ventas.ultimas', fn ($ventas) => collect($ventas)->every(fn ($v) => $v['cliente'] === 'Ferretería Sur')
            && collect($ventas)->contains(fn ($v) => $v['id'] === $cancelled->id && $v['cancelada'] === true)));
});

it('ADM-27 sin cliente vinculado no avisa de nada y no trae el bloque de compras', function () {
    $this->get(route('user.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('user-dashboard')
        ->where('cliente', null)
        ->missing('mensaje')
        ->has('ventas'));
});
