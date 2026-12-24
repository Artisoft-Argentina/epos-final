<?php

use App\Models\Sale;
use App\Models\User;
use App\Services\Functions\AuthorizeInvoiceFunction;
use App\Services\Functions\CreateAndSendInvoiceFunction;
use App\Services\Functions\CreateSaleFunction;
use App\Services\Functions\SearchClientFunction;
use App\Services\Functions\SearchProductFunction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsBusiness;

/*
 * Casos de docs/casos-prueba/administracion.md: los avisos del bot solo valen si vienen de Telegram
 * y cada herramienta corre con los permisos del usuario vinculado.
 */

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
    $this->customer = $this->createCustomer();
    $this->product = $this->createProduct(stock: 20);
});

it('ADM-35 rechaza los avisos sin la clave secreta de Telegram', function (?string $configured, ?string $sent) {
    config(['telegram-agents.webhook_secret' => $configured]);

    $this->postJson(route('telegram.webhook.admin'), ['message' => null], $sent ? ['X-Telegram-Bot-Api-Secret-Token' => $sent] : [])
        ->assertForbidden();
    $this->postJson(route('telegram.webhook.vendedor'), [], $sent ? ['X-Telegram-Bot-Api-Secret-Token' => $sent] : [])
        ->assertForbidden();
})->with([
    'sin clave en el servidor' => [null, 'cualquiera'],
    'sin clave en el aviso' => ['clave-de-telegram', null],
    'clave equivocada' => ['clave-de-telegram', 'otra-clave'],
]);

it('ADM-35 atiende el aviso que trae la clave correcta', function () {
    config(['telegram-agents.webhook_secret' => 'clave-de-telegram']);

    $this->postJson(route('telegram.webhook.admin'), [], ['X-Telegram-Bot-Api-Secret-Token' => 'clave-de-telegram'])
        ->assertOk()->assertJson(['ok' => true]);
});

it('ADM-36 las búsquedas respetan los permisos del usuario', function () {
    $seller = $this->signIn('vendedor');
    $client = $this->signIn('cliente');

    expect(SearchClientFunction::execute(['query' => 'Ferretería'], $seller))->toMatchArray(['success' => true])
        ->and(SearchProductFunction::execute(['query' => 'Martillo'], $seller))->toMatchArray(['success' => true])
        ->and(SearchClientFunction::execute(['query' => 'Ferretería'], $client))->toMatchArray(['success' => false])
        ->and(SearchProductFunction::execute(['query' => 'Martillo'], $client))->toMatchArray(['success' => false]);
});

it('ADM-36 no crea ventas sin el permiso y usa el precio de la lista, no el del modelo', function () {
    $client = $this->signIn('cliente');
    $seller = $this->signIn('vendedor');
    $items = [['articulo_id' => $this->product->id, 'cantidad' => 2, 'precio' => 1]];

    expect(CreateSaleFunction::execute(['cliente_id' => $this->customer->id, 'items' => $items], $client))->toMatchArray(['success' => false])
        ->and(Sale::query()->count())->toBe(0);

    $result = CreateSaleFunction::execute(['cliente_id' => $this->customer->id, 'items' => $items], $seller);

    $sale = Sale::query()->sole();
    expect($result)->toMatchArray(['success' => true])
        ->and((float) $sale->total)->toBe(3000.0)
        ->and($sale->user_id)->toBe($seller->id)
        ->and($sale->point_of_sale_id)->toBe($seller->point_of_sale_id);
});

it('ADM-36 no autoriza ventas ajenas, canceladas ni sin el permiso, y no llama a ARCA', function () {
    Http::preventStrayRequests();
    $owner = $this->signIn('vendedor');
    $own = $this->createSale($owner, $this->customer, $this->product);
    $cancelled = $this->createSale($owner, $this->customer, $this->product);
    $cancelled->forceFill(['payment_status' => App\Enums\PaymentStatus::Cancelled])->save();
    $other = User::factory()->create(['point_of_sale_id' => $owner->point_of_sale_id])->assignRole('vendedor');
    $client = $this->signIn('cliente');
    $function = new AuthorizeInvoiceFunction;

    expect($function->execute(['factura_id' => $own->id], $other))->toMatchArray(['success' => false])
        ->and($function->execute(['factura_id' => $cancelled->id], $owner))->toMatchArray(['success' => false])
        ->and($function->execute(['factura_id' => $own->id], $client))->toMatchArray(['success' => false])
        ->and($own->fresh()->afip_authorized)->toBeFalsy();
    Http::assertNothingSent();
});

it('ADM-36 la factura en un solo paso exige los tres permisos antes de crear nada', function () {
    Http::preventStrayRequests();
    $client = $this->signIn('cliente');

    $result = CreateAndSendInvoiceFunction::execute(['cliente' => 'Ferretería', 'productos' => [['nombre' => 'Martillo', 'cantidad' => 1]]], $client);

    expect($result)->toMatchArray(['success' => false])->and(Sale::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('ADM-36 busca clientes sin importar los acentos ni las mayúsculas', function () {
    $seller = $this->signIn('vendedor');

    foreach (['Ferretería', 'ferreteria', 'FERRETERÍA'] as $term) {
        $result = SearchClientFunction::execute(['query' => $term], $seller);

        expect($result)->toMatchArray(['success' => true])
            ->and($result['clientes'][0]['nombre'])->toBe('Ferretería Sur');
    }
});
