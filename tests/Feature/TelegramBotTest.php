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

/** Telegram y Groq simulados: cada respuesta de la IA sale de la lista, en orden. */
function fakeTelegramAndAi(array $aiReplies): void
{
    config(['telegram-agents.webhook_secret' => 'clave-de-telegram', 'telegram-agents.admin_token' => 'token-admin', 'telegram-agents.ai_provider' => 'groq', 'telegram-agents.groq.api_key' => 'clave-groq']);
    $replies = $aiReplies;
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true]),
        'api.groq.com/*' => function () use (&$replies) {
            $message = array_shift($replies);

            return Http::response(['choices' => [['message' => $message, 'finish_reason' => 'stop']]]);
        },
    ]);
}

function telegramMessage(string $text, int $telegramId = 777): Illuminate\Testing\TestResponse
{
    return test()->postJson(route('telegram.webhook.admin'), [
        'message' => ['message_id' => 1, 'chat' => ['id' => $telegramId], 'from' => ['id' => $telegramId, 'username' => 'tg'], 'text' => $text],
    ], ['X-Telegram-Bot-Api-Secret-Token' => 'clave-de-telegram']);
}

function linkedTelegramUser(User $user, int $telegramId = 777): App\Models\TelegramUser
{
    return App\Models\TelegramUser::query()->create([
        'user_id' => $user->id, 'telegram_id' => $telegramId, 'bot_type' => 'admin', 'is_verified' => true,
    ]);
}

it('ADM-37 /start entrega un código y pide vincular la cuenta antes de conversar', function () {
    fakeTelegramAndAi([]);

    telegramMessage('/start')->assertOk();
    $telegramUser = App\Models\TelegramUser::query()->sole();
    expect($telegramUser->verification_code)->not->toBeEmpty()->and($telegramUser->is_verified)->toBeFalsy();

    telegramMessage('hola')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && str_contains((string) $request['text'], 'Debes vincular'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'groq'));
});

it('ADM-37 responde con la IA y guarda la charla de una cuenta vinculada', function () {
    fakeTelegramAndAi([['role' => 'assistant', 'content' => 'Hola, ¿en qué te ayudo?']]);
    $telegramUser = linkedTelegramUser($this->signIn('vendedor'));

    telegramMessage('hola')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && $request['text'] === 'Hola, ¿en qué te ayudo?');
    expect($telegramUser->conversations()->sole())->user_message->toBe('hola')->bot_response->toBe('Hola, ¿en qué te ayudo?');
});

it('ADM-37 ejecuta la herramienta que pide la IA con los permisos del usuario vinculado', function () {
    $toolCall = fn (string $name, array $arguments) => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
        ['id' => 'call-1', 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($arguments)]],
    ]];
    fakeTelegramAndAi([$toolCall('search_client', ['query' => 'Ferretería']), $toolCall('create_sale', []), ['role' => 'assistant', 'content' => 'Listo']]);
    linkedTelegramUser($this->signIn('cliente'));

    telegramMessage('buscá a Ferretería')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'groq') && str_contains(json_encode($request['messages']), 'permiso para buscar clientes'));
    expect(Sale::query()->count())->toBe(0);
});

it('ADM-37 avisa cuando la IA no está disponible o falla, con cualquiera de los proveedores', function (string $provider) {
    fakeTelegramAndAi([]);
    config(['telegram-agents.ai_provider' => $provider, 'telegram-agents.groq.api_key' => null]);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), '*' => Http::response([], 500)]);
    linkedTelegramUser($this->signIn('vendedor'));

    telegramMessage('hola')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && str_contains((string) $request['text'], 'no está disponible'));
})->with(['groq', 'custom', 'ollama']);

it('ADM-37 responde con un error si la IA falla a mitad de la conversación', function () {
    config(['telegram-agents.webhook_secret' => 'clave-de-telegram', 'telegram-agents.admin_token' => 'token-admin', 'telegram-agents.ai_provider' => 'groq', 'telegram-agents.groq.api_key' => 'clave-groq']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), 'api.groq.com/*' => Http::response([], 500)]);
    linkedTelegramUser($this->signIn('vendedor'));

    telegramMessage('hola')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && str_contains((string) $request['text'], 'Error al procesar'));
});

it('ADM-37 ejecuta todas las herramientas y corta después de cinco vueltas', function () {
    $calls = fn (array $tools) => ['role' => 'assistant', 'content' => null, 'tool_calls' => array_map(
        fn (string $name) => ['id' => "call-{$name}", 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode(['query' => 'Martillo', 'factura_id' => '00000000-0000-0000-0000-000000000000', 'cliente' => 'Ferretería', 'productos' => [['nombre' => 'Martillo']]])]],
        $tools,
    )];
    $round = $calls(['search_product', 'authorize_invoice', 'create_and_send_invoice', 'inexistente']);
    fakeTelegramAndAi(array_fill(0, 8, $round));
    Http::preventStrayRequests();
    linkedTelegramUser($this->signIn('superadmin'));

    telegramMessage('facturá')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && $request['text'] === '✅ Operación completada');
});

it('ADM-37 responde igual si la IA falla después de una herramienta', function () {
    $tool = ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'search_client', 'arguments' => '{"query":"Ferretería"}']]]];
    config(['telegram-agents.webhook_secret' => 'clave-de-telegram', 'telegram-agents.admin_token' => 'token-admin', 'telegram-agents.ai_provider' => 'groq', 'telegram-agents.groq.api_key' => 'clave-groq']);
    $calls = 0;
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true]),
        'api.groq.com/*' => function () use (&$calls, $tool) {
            return ++$calls === 1 ? Http::response(['choices' => [['message' => $tool]]]) : Http::response([], 500);
        },
    ]);
    linkedTelegramUser($this->signIn('vendedor'));

    telegramMessage('buscá')->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && $request['text'] === '✅ Operación completada');
});

it('ADM-35 registra el webhook con la clave secreta', function () {
    config(['telegram-agents.webhook_secret' => 'clave-de-telegram', 'telegram-agents.admin_token' => 'token-admin']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

    (new App\Services\Telegram\TelegramBotService('admin'))->setWebhook('https://epos.test/api/telegram/webhook/admin');

    Http::assertSent(fn ($request) => $request['secret_token'] === 'clave-de-telegram' && $request['url'] === 'https://epos.test/api/telegram/webhook/admin');
});
