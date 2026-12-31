<?php

use App\Enums\PaymentStatus;
use App\Models\PriceList;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Setting;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->seller = $this->signIn('vendedor');
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct();
});

/** El PDF del recibo tal como lo recibe el navegador. */
function receiptPdf(Sale $sale): string
{
    return test()->get(route('sales.receipt', $sale))->assertOk()->getContent();
}

/** El texto del recibo, con los espacios normalizados, para comprobar lo que se lee en el papel. */
function receiptText(Sale $sale): string
{
    return preg_replace('/\s+/', ' ', (new Parser)->parseContent(receiptPdf($sale))->getText());
}

/** @return numeric-string|string Un PNG de prueba, para usarlo de logo. */
function pngLogo(): string
{
    $image = imagecreatetruecolor(120, 60);
    imagefill($image, 0, 0, imagecolorallocate($image, 17, 94, 89));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/** Registra un pago por la misma ruta que usa la pantalla. */
function payOnSale(Sale $sale, float $amount): void
{
    test()->post(route('payments.store', $sale), ['amount' => $amount, 'payment_method' => 'transferencia', 'payment_date' => now()->toDateString()])
        ->assertSessionHasNoErrors();
}

it('VEN-9.1 baja el recibo de una venta vigente como PDF en el navegador', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false]);

    $response = $this->get(route('sales.receipt', $sale))->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('inline')
        ->toContain(sprintf('recibo-%s-%04d-%08d-%s.pdf', $sale->voucher_letter, $sale->pos_number, $sale->invoice_number, $sale->date->format('Y-m-d')))
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('VEN-9.2 trae los datos de la empresa cargados en Empresa', function () {
    Setting::query()->first()->update([
        'trade_name' => 'Corralón Norte', 'business_name' => 'Norte Hermanos SA', 'tax_id' => '30710955057',
        'commercial_address' => 'Av. San Martín 1234', 'phone' => '261 456-7890', 'email' => 'ventas@norte.com.ar',
    ]);
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);

    expect(receiptText($sale))
        ->toContain('Corralón Norte')
        ->toContain('Norte Hermanos SA')
        ->toContain('CUIT 30-71095505-7')
        ->toContain('Responsable Inscripto')
        ->toContain('Av. San Martín 1234')
        ->toContain('Tel. 261 456-7890')
        ->toContain('ventas@norte.com.ar');
});

it('VEN-9.3 muestra el logo cargado y genera igual sin logo o con el archivo faltante', function () {
    Storage::fake('public');
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);

    expect(receiptPdf($sale))->not->toContain('/Subtype /Image');

    Setting::query()->first()->update(['logo' => 'logos/no-existe.png']);
    expect(receiptPdf($sale))->not->toContain('/Subtype /Image');

    Storage::disk('public')->put('logos/logo.png', pngLogo());
    Setting::query()->first()->update(['logo' => 'logos/logo.png']);
    expect(Setting::query()->first()->logoDataUri())->toStartWith('data:image/png;base64,')
        ->and(receiptPdf($sale))->toContain('/Subtype /Image');
});

it('VEN-9.3 convierte a PNG un logo WebP, que DomPDF no dibuja', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/logo.webp', (function () {
        $image = imagecreatetruecolor(120, 60);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    })());
    Setting::query()->first()->update(['logo' => 'logos/logo.webp']);
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);

    $logo = Setting::query()->first()->logoDataUri();
    $converted = imagecreatefromstring(base64_decode(substr($logo, strlen('data:image/png;base64,'))));

    expect($logo)->toStartWith('data:image/png;base64,')
        ->and((imagecolorat($converted, 0, 0) >> 24) & 127)->toBe(127)
        ->and(receiptPdf($sale))->toContain('/Subtype /Image');
})->skip(! function_exists('imagewebp'), 'Este PHP no tiene GD con soporte WebP');

it('VEN-9.4 lista los pagos y muestra el mismo pagado y saldo que la venta', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false, 'payment_amount' => 1000]);
    payOnSale($sale, 700);
    $sale = $sale->fresh()->load('payments');

    $text = receiptText($sale);

    expect($sale->total_paid)->toBe(1700.0)
        ->and($text)
        ->toContain('Transferencia $ 700,00')
        ->toContain('Efectivo $ 1.000,00')
        ->toContain('Pagado $ 1.700,00')
        ->toContain('Saldo pendiente $ 1.300,00')
        ->not->toContain('NaN');
});

it('VEN-9.5 marca PAGADA una venta saldada y omite los pagos de una sin cobrar', function () {
    $paid = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false, 'payment_amount' => 3000]);
    $unpaid = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false]);

    expect(receiptText($paid))->toContain('PAGADA')->toContain('Saldo pendiente $ 0,00')
        ->and(receiptText($unpaid))->not->toContain('PAGADA')->not->toContain('PAGOS')->toContain('Saldo pendiente $ 3.000,00');
});

it('VEN-9.6 no muestra un pago eliminado y el saldo lo refleja', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false, 'payment_amount' => 1000]);
    payOnSale($sale, 700);
    expect(receiptText($sale))->toContain('$ 700,00');

    $this->delete(route('payments.destroy', SalePayment::query()->where('amount', 700)->firstOrFail()))->assertRedirect();

    expect(receiptText($sale))->not->toContain('$ 700,00')->toContain('Pagado $ 1.000,00')->toContain('Saldo pendiente $ 2.000,00');
});

it('VEN-9.7 muestra subtotal, recargo, descuento y el total de la venta', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 2, ['auto_delivery' => false, 'surcharge' => 200, 'additional_discount' => 150]);

    expect((float) $sale->total)->toBe(3050.0)
        ->and(receiptText($sale))
        ->toContain('Subtotal $ 3.000,00')
        ->toContain('Recargo $ 200,00')
        ->toContain('Descuento - $ 150,00')
        ->toContain('Total $ 3.050,00');
});

it('VEN-9.8 una venta sin CAE dice que no es válida como factura y no cita ninguna', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);

    expect(receiptText($sale))->toContain('Documento no válido como factura')->not->toContain('CAE')->not->toContain('Factura electrónica');
});

it('VEN-9.9 una venta autorizada cita la factura y la factura fiscal sigue siendo otro PDF', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    $sale->forceFill(['cae' => '74123456789012', 'cae_expiration' => '2026-12-30', 'afip_authorized' => true])->save();
    $voucher = sprintf('%s %04d-%08d', $sale->voucher_letter, $sale->pos_number, $sale->invoice_number);

    expect(receiptText($sale))
        ->toContain('Documento no válido como factura')
        ->toContain("Factura electrónica N° {$voucher} · CAE 74123456789012 · Vto. 30/12/2026");

    $invoice = $this->get(route('sales.pdf', $sale))->assertOk();
    expect($invoice->headers->get('content-disposition'))->toContain("attachment; filename=factura-{$sale->invoice_number}.pdf");
});

it('VEN-9.10 no genera el recibo de una venta cancelada', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    $this->patch(route('sales.cancel', $sale))->assertRedirect(route('sales.index'));

    $this->from(route('sales.show', $sale))->get(route('sales.receipt', $sale))
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHas('error');

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Cancelled);
});

it('VEN-9.11 no deja bajar el recibo a quien no tiene el permiso', function () {
    $sale = $this->createSale($this->seller, $this->customer, $this->product, 1, ['auto_delivery' => false]);
    $this->signIn('cliente');

    $this->get(route('sales.receipt', $sale))->assertForbidden();
});

it('VEN-9.12 genera el recibo de un cliente sin CUIT, DNI ni domicilio sin dejar etiquetas vacías', function () {
    $customer = $this->createCustomer(['business_name' => 'Cliente Mostrador', 'dni' => null, 'tax_id' => null, 'address' => null]);
    $sale = $this->createSale($this->seller, $customer, $this->product, 1, ['auto_delivery' => false]);

    $text = receiptText($sale);

    expect($text)->toContain('Cliente Mostrador')->not->toContain('DNI')
        ->and(substr_count($text, 'CUIT'))->toBe(1);
});

it('VEN-9.13 genera el recibo de una venta con 40 líneas sin perder ninguna', function () {
    $items = collect(range(1, 40))->map(fn (int $number) => [
        'product_id' => $this->createProduct(attributes: ['sku' => "ART-{$number}", 'name' => "Artículo número {$number}"])->id,
        'quantity' => 1,
        'price' => 1500,
    ])->all();
    $sale = app(SaleService::class)->create([
        'customer_id' => $this->customer->id, 'items' => $items, 'price_list_id' => PriceList::query()->value('id'),
        'payment_method' => 'efectivo', 'payment_amount' => 0, 'auto_delivery' => false,
    ], $this->seller)->fresh();

    $pdf = (new Parser)->parseContent(receiptPdf($sale));
    $text = preg_replace('/\s+/', ' ', $pdf->getText());

    expect(count($pdf->getPages()))->toBeGreaterThan(1)
        ->and($text)->toContain('Total $ 60.000,00');
    foreach (range(1, 40) as $number) {
        expect($text)->toContain("Artículo número {$number} ");
    }
});
