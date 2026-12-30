<?php

use App\Enums\PaymentStatus;
use App\Enums\SaleCondition;
use App\Models\Delivery;
use App\Models\PriceList;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Services\SaleService;

/*
 * Casos de docs/casos-prueba/ventas.md que se recorren en la pantalla.
 */

beforeEach(function () {
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct(stock: 10);
});

/** Abre el POS, elige al cliente y agrega el artículo. */
function openPos()
{
    return test()->pick(visit('/sales/create'), 'Seleccionar', 'Ferretería Sur')->click('Martillo');
}

/** El comprobante como lo muestra la pantalla: `B 0001-00000001`. */
function voucherOf(Sale $sale): string
{
    return sprintf('%s %04d-%08d', $sale->voucher_letter, $sale->pos_number, $sale->invoice_number);
}

/**
 * Sección 4: una venta vigente de $3.000 con $1.000 cobrados y otra de $1.500,
 * cobrada $500 y cancelada.
 *
 * @return array{0: Sale, 1: Sale}
 */
function openAndCancelledSales(): array
{
    $open = test()->createSale(test()->seller, test()->customer, test()->product, 2, ['payment_amount' => 1000]);
    $cancelled = test()->createSale(test()->seller, test()->customer, test()->product, 1, ['payment_amount' => 500, 'auto_delivery' => false]);
    app(SaleService::class)->cancel($cancelled);

    return [$open, $cancelled->fresh()];
}

/** Las props con las que el servidor armó la pantalla, para lo que se dibuja en un gráfico. */
function pageProps($page): array
{
    return $page->script("JSON.parse(document.getElementById('app').dataset.page).props");
}

// 1. Cobro y saldo pendiente

it('VEN-1.1 cobra una venta de contado', function () {
    openPos()
        ->press('[type="submit"]')
        ->assertSee('Revisá la venta')
        ->press('Confirmar venta')
        ->assertPathIs('/sales')
        ->assertSee('Ferretería Sur')
        ->assertSee('Pagada')
        ->assertNoJavaScriptErrors();

    $sale = Sale::query()->sole();
    expect($sale->payment_status)->toBe(PaymentStatus::Paid)
        ->and($sale->sale_condition)->toBe(SaleCondition::Cash)
        ->and((float) $sale->total)->toBe(1500.0)
        ->and((float) $sale->payments()->sum('amount'))->toBe(1500.0)
        ->and($sale->voucher_letter)->toBe('B');
});

it('VEN-1.2 deja saldo pendiente si el cliente paga una parte', function () {
    openPos()
        ->click('#auto_payment')
        ->fill('internal:attr=[placeholder="0.00"]', '500')
        ->assertSee('Saldo pendiente')
        ->press('[type="submit"]')
        ->press('Confirmar venta')
        ->assertPathIs('/sales')
        ->assertSee('Parcial');

    $sale = Sale::query()->sole();
    expect($sale->payment_status)->toBe(PaymentStatus::Partial)
        ->and($sale->sale_condition)->toBe(SaleCondition::Credit)
        ->and((float) $sale->payments()->sum('amount'))->toBe(500.0);
});

it('VEN-1.5 registra el pago que salda una venta', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product);

    $page = visit('/sales')
        ->click('[aria-label="Registrar pago"]')
        ->assertPathIs("/sales/{$sale->id}/payments/create")
        ->fill('amount', '1500');

    $this->pick($page, 'Seleccionar método', 'Transferencia')
        ->press('[type="submit"]')
        ->assertSee('Pagada');

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('VEN-1.8 rechaza en el formulario un pago mayor al saldo', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product);

    $page = visit("/sales/{$sale->id}/payments/create")->fill('amount', '2000');

    $this->pick($page, 'Seleccionar método', 'Transferencia')
        ->press('[type="submit"]')
        ->assertSee('El pago supera el saldo pendiente');

    expect($sale->payments()->count())->toBe(0);
});

it('VEN-1.10 muestra los importes de una venta con dos pagos', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500]);
    SalePayment::query()->create([
        'sale_id' => $sale->id, 'amount' => 500, 'payment_method' => 'transferencia',
        'payment_date' => now(), 'user_id' => $this->seller->id,
    ]);
    $sale->recalcPaymentStatus();

    visit("/sales/{$sale->id}")
        ->assertSee('$1000.00')
        ->assertSee('$500.00')
        ->assertDontSee('NaN');
});

// 2. Entregas y stock

it('VEN-2.2 no descuenta stock hasta entregar la mercadería', function () {
    openPos()
        ->click('#auto_delivery')
        ->press('[type="submit"]')
        ->press('Confirmar venta')
        ->assertPathIs('/sales');

    expect(Delivery::query()->sole()->status)->toBe(Delivery::STATUS_PENDING)
        ->and($this->stockOf($this->product))->toBe(10);
});

it('VEN-2.3 entrega una venta pendiente y descuenta el stock', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 3, ['auto_delivery' => false]);

    visit("/deliveries?status=pending&sale_id={$sale->id}")
        ->click('[aria-label="Marcar entregada"]')
        ->assertSee('Stock disponible: 10')
        ->press('Confirmar entrega')
        ->assertSee('No hay entregas.');

    expect($sale->deliveries()->sole()->status)->toBe(Delivery::STATUS_DELIVERED)
        ->and($this->stockOf($this->product))->toBe(7);
});

it('VEN-2.6 no registra nada si no alcanza el stock', function () {
    $movements = StockMovement::query()->count();

    openPos()
        ->fill('[aria-label="Cantidad"]', '50')
        ->assertSee('Falta 40')
        ->press('[type="submit"]')
        ->press('Confirmar venta')
        ->assertSee('Stock insuficiente');

    expect(Sale::query()->count())->toBe(0)
        ->and(Delivery::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe($movements)
        ->and($this->stockOf($this->product))->toBe(10);
});

// 3. Cancelación

it('VEN-3.1 cancela una venta entregada y repone el stock', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['payment_amount' => 3000]);
    expect($this->stockOf($this->product))->toBe(8);

    visit('/sales')
        ->click('[aria-label="Cancelar venta"]')
        ->assertSee('Se restaurará el inventario')
        ->click('internal:role=dialog >> internal:role=button[name="Cancelar venta"i]')
        ->assertSee('Cancelada');

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Cancelled)
        ->and($this->stockOf($this->product))->toBe(10)
        ->and(StockMovement::query()->where('type', StockMovement::TYPE_RETURN)->sole()->quantity)->toBe(2);
});

// 4. Consistencia entre pantallas

it('VEN-4.1 el detalle de una venta cancelada no muestra saldo', function () {
    [, $cancelled] = openAndCancelledSales();

    visit("/sales/{$cancelled->id}")
        ->assertSee('Venta cancelada — $500.00 acreditados al cliente')
        ->assertDontSee('$1000.00');
});

it('VEN-4.2 las tarjetas del estado de cuenta excluyen la venta cancelada', function () {
    openAndCancelledSales();
    $this->signIn('admin');

    visit("/customers/{$this->customer->id}")
        ->assertSee('$3.000,00')
        ->assertSee('$1.000,00')
        ->assertSee('$2.000,00')
        ->assertSee('$500,00')
        ->assertDontSee('$4.500,00');
});

it('VEN-4.3 el saldo de la última fila del estado de cuenta coincide con la tarjeta', function () {
    [, $cancelled] = openAndCancelledSales();
    $this->signIn('admin');

    $page = visit("/customers/{$this->customer->id}")
        ->click('Historial Comercial')
        ->assertSee('Anulación Factura '.voucherOf($cancelled));

    $lastBalance = $page->script("[...document.querySelectorAll('table tbody tr')].pop().lastElementChild.innerText.trim()");

    expect($lastBalance)->toBe('$2.000,00');
});

it('VEN-4.6 el portal del cliente muestra la cancelada como Cancelada', function () {
    openAndCancelledSales();
    $client = $this->signIn('cliente');
    $this->customer->update(['email' => $client->email, 'user_id' => $client->id]);

    visit('/client/dashboard')
        ->assertSee('Mis Compras')
        ->assertSee('Parcial')
        ->assertSee('Cancelada');
});

it('VEN-4.7 el dashboard no cuenta la venta cancelada', function () {
    openAndCancelledSales();
    $this->signIn('admin');

    $page = visit('/admin/dashboard')->assertSee('Total Ventas');
    $props = pageProps($page);

    expect((float) $props['totalSales'])->toBe(3000.0)
        ->and((float) collect($props['dailySales'])->sum('day_total'))->toBe(3000.0)
        ->and((float) collect($props['salesBySeller'])->sum('total_amount'))->toBe(3000.0)
        ->and((int) collect($props['topProducts'])->sum('total_sold'))->toBe(2);
});

it('VEN-4.8 el saldo de impagas suma solo pendientes y parciales', function () {
    openAndCancelledSales();
    $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 1500]);
    $this->signIn('admin');

    $page = visit('/admin/dashboard')->assertSee('Saldo Impagas')->assertSee('$2.000,00');

    expect((float) pageProps($page)['unpaidBalance'])->toBe(2000.0);
});

it('VEN-4.9 la lista no ofrece acciones sobre una venta cancelada', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['payment_amount' => 500, 'auto_delivery' => false]);
    app(SaleService::class)->cancel($sale);
    $this->signIn('admin');

    visit('/sales')
        ->assertSee('Cancelada')
        ->assertPresent('[aria-label="Ver"]')
        ->assertNotPresent('[aria-label="Editar"]')
        ->assertNotPresent('[aria-label="Registrar pago"]')
        ->assertNotPresent('[aria-label^="Marcar entregas"]')
        ->assertNotPresent('[aria-label="Autorizar AFIP"]')
        ->assertNotPresent('[aria-label="Cancelar venta"]');
});

// 5. Numeración e identificación

it('VEN-5.5 muestra el comprobante completo', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product);

    visit('/sales')->assertSee(voucherOf($sale));
    visit("/sales/{$sale->id}")->assertSee('Venta '.voucherOf($sale));
});

it('VEN-5.6 el diálogo de cancelación nombra comprobante, cliente e importe', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product);

    visit('/sales')
        ->click('[aria-label="Cancelar venta"]')
        ->assertSee('¿Cancelar la '.voucherOf($sale).' de Ferretería Sur por $1.500,00?')
        ->assertSee('La cancelación no se puede deshacer');
});

// 7. En el mostrador

it('VEN-7.1 agrega el artículo con el código exacto del lector', function () {
    $this->product->update(['barcode' => '7790001000017']);
    $this->createProduct(stock: 5, attributes: ['sku' => 'PIN-1', 'name' => 'Pinza', 'barcode' => '7790001000024']);
    $search = '[placeholder^="Buscar por nombre"]';

    $this->pick(visit('/sales/create'), 'Seleccionar', 'Ferretería Sur')
        ->type($search, '7790001000017')
        ->keys($search, 'Enter')
        ->press('[type="submit"]')
        ->press('Confirmar venta')
        ->assertPathIs('/sales');

    expect(Sale::query()->sole()->products->pluck('name')->all())->toBe(['Martillo']);
});

it('VEN-7.2 cobra una venta desde el celular', function () {
    $page = visit('/sales/create')->on()->mobile()
        ->click('Martillo')
        ->press('Continuar');

    $this->pick($page, 'Seleccionar', 'Ferretería Sur')
        ->press('Continuar')
        ->press('Revisar')
        ->press('Confirmar venta')
        ->assertPathIs('/sales');

    expect(Sale::query()->sole()->payment_status)->toBe(PaymentStatus::Paid);
});

/** Una segunda lista a la que ningún artículo tiene precio todavía. */
function listWithoutPrices(): PriceList
{
    return PriceList::query()->create(['name' => 'Gremio', 'percentage' => 100, 'pricing_strategy' => 'list', 'active' => true]);
}

it('VEN-7.3 no deja agregar un artículo que no tiene precio en la lista elegida', function () {
    listWithoutPrices();

    $page = $this->pick(visit('/sales/create'), 'Mostrador', 'Gremio')->assertSee('Sin precio en esta lista');

    // El clic llega igual que el de una persona: la ficha usa `aria-disabled` y no `disabled`, y Playwright no clickea lo deshabilitado.
    $page->script("document.querySelector('[aria-disabled=\"true\"]').click()");

    $page->assertSee('no tiene precio en esta lista')->assertSee('Elegí un artículo del catálogo para comenzar');
});

it('VEN-7.4 avisa y frena la venta si la nueva lista no tiene precio de un artículo del carrito', function () {
    listWithoutPrices();

    $page = $this->pick(visit('/sales/create'), 'Seleccionar', 'Ferretería Sur')
        ->click('Martillo')
        ->assertScript("document.querySelector('[type=\"submit\"]').disabled", false)
        ->click('[title="Cambiar el cliente o la lista de precios"]');

    $this->pick($page, 'Mostrador', 'Gremio')
        ->assertSee('Sin precio en esta lista')
        ->assertScript("document.querySelector('[type=\"submit\"]').disabled", true);
});

it('VEN-7.5 cierra el diálogo de confirmación cuando el servidor rechaza la venta', function () {
    $page = $this->pick(visit('/sales/create'), 'Seleccionar', 'Ferretería Sur')
        ->click('Martillo')
        ->click('[title="Corregir el precio"]')
        ->type('#price-'.$this->product->id, '500')
        ->press('[type="submit"]')
        ->assertSee('Revisá la venta')
        ->press('Confirmar venta');

    $page->assertSee('no puede ser menor al costo');
    $page->assertDontSee('Revisá la venta');

    expect(Sale::query()->count())->toBe(0);
});

// 9. Recibo de la venta

it('VEN-9.14 ofrece el recibo en el detalle y en la lista solo de una venta vigente', function () {
    $open = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    $cancelled = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    app(SaleService::class)->cancel($cancelled);

    $list = visit('/sales')->assertSee('Cancelada')->assertPresent('[aria-label="Recibo"]');
    expect($list->script('document.querySelectorAll(\'a[href$="/receipt"]\').length'))->toBe(1);

    visit("/sales/{$open->id}")->assertPresent('[href$="/receipt"]');
    visit("/sales/{$cancelled->id}")->assertNotPresent('[href$="/receipt"]');
});
