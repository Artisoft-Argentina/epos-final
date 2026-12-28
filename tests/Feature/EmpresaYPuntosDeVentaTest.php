<?php

use App\Enums\PaymentStatus;
use App\Models\PointOfSale;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
});

/** @return array<string, mixed> */
function posData(array $overrides = []): array
{
    return [
        'name' => 'Caja 2', 'pos_number' => 7, 'warehouse_id' => Warehouse::isDefault()->value('id'),
        'is_default' => false, 'active' => true, ...$overrides,
    ];
}

/** @return array<string, mixed> */
function props(string $url): array
{
    return AssertableInertia::fromTestResponse(test()->get($url)->assertOk())->toArray()['props'];
}

it('ADM-05 guarda los datos de la empresa y salen en la factura', function () {
    $this->signIn('admin');

    $this->post(route('empresa.store'), [
        'business_name' => 'Ferretería Norte SA', 'trade_name' => 'Norte', 'tax_id' => 30500010912,
        'tax_status' => 'Responsable Inscripto', 'address' => 'Mitre 123',
    ])->assertRedirect(route('empresa.index'))->assertSessionHas('success');

    $empresa = Setting::first();
    expect(Setting::count())->toBe(1)->and($empresa->business_name)->toBe('Ferretería Norte SA');

    $sale = $this->createSale($this->signIn('vendedor'), $this->createCustomer(), $this->createProduct(), 1, ['auto_delivery' => false]);
    $html = view('pdf.factura', ['factura' => $sale->load(['customer', 'products']), 'empresa' => $empresa])->render();

    expect($html)->toContain('Ferretería Norte SA')->toContain('30500010912')->toContain('Mitre 123');
});

it('ADM-05 no deja cambiar por la empresa las claves de MercadoPago ni otros campos que el formulario no tiene', function () {
    $this->signIn('admin');
    Setting::first()->update(['mp_access_token' => 'APP_USR-original-0001', 'mp_environment' => 'production']);

    $this->post(route('empresa.store'), [
        'business_name' => 'Otra SA', 'mp_access_token' => 'APP_USR-intruso-9999', 'mp_environment' => 'sandbox', 'active' => false,
    ])->assertRedirect();

    $empresa = Setting::first()->fresh();
    expect($empresa->business_name)->toBe('Otra SA')
        ->and($empresa->mp_access_token)->toBe('APP_USR-original-0001')
        ->and($empresa->mp_environment)->toBe('production')
        ->and($empresa->active)->not->toBeFalse();
});

it('ADM-05 rechaza una condición de ambiente o un email inválido', function () {
    $this->signIn('admin');

    $this->post(route('empresa.store'), ['afip_environment' => 'otro', 'email' => 'no-es-un-mail'])
        ->assertSessionHasErrors(['afip_environment', 'email']);
});

it('ADM-05 el vendedor no puede ver ni cambiar los datos de la empresa', function () {
    $this->signIn('vendedor');

    $this->get(route('empresa.index'))->assertForbidden();
    $this->post(route('empresa.store'), ['business_name' => 'X'])->assertForbidden();
    expect(Setting::first()->business_name)->toBe('Empresa de Prueba');
});

it('ADM-06 crea un punto de venta con su numeración desde 1 y no repite el número', function () {
    $this->signIn('admin');

    $this->post(route('puntos-venta.store'), posData())->assertRedirect(route('puntos-venta.index'));
    $pos = PointOfSale::where('pos_number', 7)->first();
    expect($pos->next_invoice_number_a)->toBe(1)->and($pos->next_invoice_number_b)->toBe(1)->and($pos->next_invoice_number_c)->toBe(1);

    $this->post(route('puntos-venta.store'), posData(['name' => 'Repetida']))->assertSessionHasErrors('pos_number');
    expect(PointOfSale::where('pos_number', 7)->count())->toBe(1);
});

it('ADM-06 marcar un punto de venta como predeterminado desmarca al anterior', function () {
    $this->signIn('admin');
    $anterior = PointOfSale::getDefault();

    $this->post(route('puntos-venta.store'), posData(['is_default' => true]))->assertRedirect();

    expect(PointOfSale::where('is_default', true)->count())->toBe(1)
        ->and($anterior->fresh()->is_default)->toBeFalse()
        ->and(PointOfSale::getDefault()->pos_number)->toBe(7);
});

it('ADM-06 no deja al sistema sin punto de venta predeterminado ni desactivarlo', function () {
    $this->signIn('admin');
    $default = PointOfSale::getDefault();
    $datos = posData(['name' => $default->name, 'pos_number' => $default->pos_number, 'warehouse_id' => $default->warehouse_id]);

    $this->put(route('puntos-venta.update', $default), [...$datos, 'is_default' => false])->assertSessionHas('error');
    $this->put(route('puntos-venta.update', $default), [...$datos, 'is_default' => true, 'active' => false])->assertSessionHas('error');

    $default->refresh();
    expect($default->is_default)->toBeTrue()->and($default->active)->toBeTrue();
});

it('ADM-06 no elimina un punto de venta con ventas, con vendedores o el de la tienda', function () {
    $this->signIn('admin');
    $default = PointOfSale::getDefault();

    $conVendedor = PointOfSale::create(posData(['name' => 'Con vendedor', 'pos_number' => 8]));
    User::factory()->create(['point_of_sale_id' => $conVendedor->id])->assignRole('vendedor');
    $deLaTienda = PointOfSale::create(posData(['name' => 'Tienda', 'pos_number' => 9]));
    Setting::first()->update(['default_ecommerce_point_of_sale_id' => $deLaTienda->id]);
    $libre = PointOfSale::create(posData(['name' => 'Libre', 'pos_number' => 10]));

    $this->delete(route('puntos-venta.destroy', $default))->assertSessionHas('error');
    $this->delete(route('puntos-venta.destroy', $conVendedor))->assertSessionHas('error');
    $this->delete(route('puntos-venta.destroy', $deLaTienda))->assertSessionHas('error');
    expect(PointOfSale::whereIn('id', [$default->id, $conVendedor->id, $deLaTienda->id])->count())->toBe(3);

    $this->delete(route('puntos-venta.destroy', $libre))->assertRedirect(route('puntos-venta.index'));
    expect(PointOfSale::find($libre->id))->toBeNull();
});

it('ADM-06 el administrador solo puede vender desde un punto de venta activo', function () {
    $this->signIn('admin');
    $inactivo = PointOfSale::create(posData(['name' => 'Cerrada', 'pos_number' => 11, 'active' => false]));
    $activo = PointOfSale::create(posData(['name' => 'Abierta', 'pos_number' => 12]));

    $this->post(route('puntos-venta.set-active'), ['point_of_sale_id' => $inactivo->id])->assertSessionHasErrors('point_of_sale_id');
    expect(session('active_point_of_sale_id'))->toBeNull();

    $this->post(route('puntos-venta.set-active'), ['point_of_sale_id' => $activo->id])->assertSessionHas('success');
    expect(session('active_point_of_sale_id'))->toBe($activo->id);
});

it('ADM-06 el vendedor no administra los puntos de venta', function () {
    $this->signIn('vendedor');

    $this->get(route('puntos-venta.index'))->assertForbidden();
    $this->post(route('puntos-venta.store'), posData())->assertForbidden();
});

it('ADM-07 el panel y el Excel dejan afuera las ventas canceladas y dan los mismos totales', function () {
    $vendedor = $this->signIn('vendedor');
    $cliente = $this->createCustomer();
    $producto = $this->createProduct(20);
    $vigente = $this->createSale($vendedor, $cliente, $producto, 2, ['auto_delivery' => false]);
    $cancelada = $this->createSale($vendedor, $cliente, $producto, 3, ['auto_delivery' => false]);
    $cancelada->forceFill(['payment_status' => PaymentStatus::Cancelled])->save();
    $this->signIn('admin');

    $panel = props(route('admin.dashboard'));
    expect((float) $panel['totalSales'])->toBe((float) $vigente->total)
        ->and((float) $panel['unpaidBalance'])->toBe((float) $vigente->total)
        ->and((int) $panel['topProducts'][0]['total_sold'])->toBe(2)
        ->and($panel['salesBySeller'])->toHaveCount(1);

    Excel::fake();
    $this->get(route('dashboard.export'))->assertOk();
    Excel::assertDownloaded('reporte-dashboard-'.now()->startOfMonth()->format('Y-m-d').'-'.now()->endOfMonth()->format('Y-m-d').'.xlsx', function ($export) use ($vigente) {
        $resumen = $export->sheets()[0]->array();

        $total = '$'.number_format((float) $vigente->total, 2);
        $products = $export->sheets()[1]->array();
        $sellers = $export->sheets()[2]->array();
        $daily = $export->sheets()[3]->array();

        return $resumen[0][1] === $total
            && $resumen[3][1] === $total
            && (int) $products[0][1] === 2
            && count($sellers) === 1 && $sellers[0][2] === $total
            && count($daily) === 1 && $daily[0][1] === $total
            && collect($export->sheets())->map(fn ($sheet) => $sheet->title())->all() === ['Resumen', 'Productos Más Vendidos', 'Ventas por Vendedor', 'Ventas Diarias']
            && collect($export->sheets())->every(fn ($sheet) => count($sheet->headings()) >= 2);
    });
});

it('ADM-07 el vendedor no ve el panel ni lo exporta', function () {
    $this->signIn('vendedor');

    $this->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('dashboard.export'))->assertForbidden();
});

it('ADM-08 guarda las claves de MercadoPago y no devuelve el token completo', function () {
    $this->signIn('admin');
    $token = 'APP_USR-1234567890-abcdefghij-secreto-9876';

    $this->post(route('mercadopago.update'), ['access_token' => $token, 'public_key' => 'APP_USR-public-key-1', 'ambiente' => 'production'])
        ->assertSessionHas('success');

    $setting = Setting::first();
    expect($setting->mp_access_token)->toBe($token)->and($setting->mp_environment)->toBe('production');

    $respuesta = $this->get(route('mercadopago.settings'))->assertOk();
    $config = props(route('mercadopago.settings'))['config'];
    expect($config['configured'])->toBeTrue()
        ->and($config['token_hint'])->not->toBe($token)->and($config['token_hint'])->toContain('...')
        ->and($respuesta->getContent())->not->toContain($token);
});

it('ADM-08 rechaza claves vacías, cortas o un ambiente inválido', function () {
    $this->signIn('admin');

    $this->post(route('mercadopago.update'), ['access_token' => 'corto', 'public_key' => '', 'ambiente' => 'otro'])
        ->assertSessionHasErrors(['access_token', 'public_key', 'ambiente']);
    expect(Setting::first()->mp_access_token)->toBeNull();
});

it('ADM-08 el vendedor no ve ni cambia las claves de MercadoPago', function () {
    $this->signIn('vendedor');

    $this->get(route('mercadopago.settings'))->assertForbidden();
    $this->post(route('mercadopago.update'), ['access_token' => 'APP_USR-1234567890', 'public_key' => 'APP_USR-public-1', 'ambiente' => 'sandbox'])
        ->assertForbidden();
});

it('ADM-05 la empresa ya no guarda contadores de numeración y no toca los del punto de venta', function () {
    $this->signIn('admin');
    $pos = PointOfSale::query()->first();
    $before = $pos->only(['next_invoice_number_a', 'next_invoice_number_b', 'next_invoice_number_c']);
    $obsolete = ['next_invoice_number', 'next_order_number', 'next_quote_number', 'next_payment_number', 'next_receipt_number'];

    $this->post(route('empresa.store'), [
        'business_name' => 'Norte SA', 'next_invoice_number' => 900, 'next_order_number' => 900, 'next_quote_number' => 900,
        'next_payment_number' => 900, 'next_receipt_number' => 900,
    ])->assertRedirect();

    expect(collect($obsolete)->filter(fn (string $column) => Schema::hasColumn('settings', $column)))->toBeEmpty()
        ->and($pos->fresh()->only(array_keys($before)))->toBe($before);
});

it('ADM-06 el punto de venta no tiene letra por defecto: se crea y se edita sin ese campo y lo que llegue se ignora', function () {
    $this->signIn('admin');

    expect(Schema::hasColumn('points_of_sale', 'voucher_letter_default'))->toBeFalse();

    $this->post(route('puntos-venta.store'), posData())->assertSessionHasNoErrors();
    $pos = PointOfSale::where('pos_number', 7)->first();
    expect($pos)->not->toBeNull();

    $this->put(route('puntos-venta.update', $pos), posData(['name' => 'Sucursal Norte', 'voucher_letter_default' => 'A']))->assertSessionHasNoErrors();
    expect($pos->fresh()->name)->toBe('Sucursal Norte')->and($pos->fresh()->getAttributes())->not->toHaveKey('voucher_letter_default');
});

it('ADM-38 las pantallas de almacenes, puntos de venta, empresa y transferencias usan páginas con nombre en inglés', function () {
    $this->signIn('admin');

    $this->get(route('almacenes.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Warehouses/Index'));
    $this->get(route('almacenes.create'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Warehouses/Create'));
    $this->get(route('puntos-venta.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('PointsOfSale/Index'));
    $this->get(route('puntos-venta.create'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('PointsOfSale/Create'));
    $this->get(route('empresa.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Company/Index'));
    $this->get(route('transferencias.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('StockTransfers/Index'));
    $this->get(route('asistente-compras.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('PurchaseAssistant/Index'));
});
