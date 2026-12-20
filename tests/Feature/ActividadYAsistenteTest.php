<?php

use App\Models\TelegramUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

/** @return array<string, mixed> */
function activityProps($response): array
{
    return AssertableInertia::fromTestResponse($response)->toArray()['props'];
}

it('ADM-09 muestra quién cambió qué y cuándo', function () {
    $admin = $this->signIn('admin');
    $this->createSale($admin, $this->createCustomer(), $this->createProduct());

    $props = activityProps($this->get(route('activity-log.index'))->assertOk());
    $first = $props['activities']['data'][0];

    expect($first['causer']['name'])->toBe($admin->name)
        ->and($first['subject_type'])->toBe('App\Models\Sale')
        ->and($first['created_at'])->not->toBeEmpty()
        ->and(collect($props['activities']['data'])->pluck('description'))->toContain('created');
});

it('ADM-09 lista de a 20 y primero lo más reciente', function () {
    $this->signIn('superadmin');

    foreach (range(1, 25) as $i) {
        activity()->log("acción $i");
    }

    $props = activityProps($this->get(route('activity-log.index'))->assertOk());

    expect($props['activities']['data'])->toHaveCount(20)
        ->and($props['activities']['last_page'])->toBe(2)
        ->and($props['activities']['data'][0]['description'])->toBe('acción 25');
});

it('ADM-09 una acción sin usuario figura sin causante', function () {
    $this->signIn('admin');
    activity()->causedByAnonymous()->log('tarea programada');

    $first = activityProps($this->get(route('activity-log.index'))->assertOk())['activities']['data'][0];

    expect($first['causer'])->toBeNull();
});

it('ADM-09 solo la ve quien tiene el permiso', function (string $role, bool $allowed) {
    $this->signIn($role);
    Activity::query()->count();

    $response = $this->get(route('activity-log.index'));

    $allowed ? $response->assertOk() : $response->assertForbidden();
})->with([
    'superadmin' => ['superadmin', true],
    'admin' => ['admin', true],
    'vendedor' => ['vendedor', false],
    'cliente' => ['cliente', false],
]);

it('ADM-10 reenvía el mensaje y el historial al asistente y devuelve su respuesta', function () {
    config(['telegram-agents.custom_api.url' => 'http://asistente.test']);
    Http::fake(['asistente.test/chat' => Http::response('Tenés 3 ventas hoy.')]);
    $this->signIn('vendedor');

    $this->postJson(route('chat.send'), [
        'message' => '¿Cuántas ventas hice hoy?',
        'history' => [['role' => 'user', 'content' => 'Hola'], ['role' => 'assistant', 'content' => 'Buen día']],
    ])->assertOk()->assertJson(['response' => 'Tenés 3 ventas hoy.']);

    Http::assertSent(fn ($request) => $request->url() === 'http://asistente.test/chat'
        && count($request['messages']) === 3
        && $request['messages'][2] === ['role' => 'user', 'content' => '¿Cuántas ventas hice hoy?']);
});

it('ADM-10 avisa si el asistente no responde', function (callable $fake) {
    $fake();
    $this->signIn('vendedor');

    $this->postJson(route('chat.send'), ['message' => 'Hola'])
        ->assertStatus(503)
        ->assertJson(['response' => 'El asistente no está disponible por ahora. Si sigue así, avisale a un administrador.']);
})->with([
    'error del servicio' => [fn () => Http::fake(['*' => Http::response('falta la clave', 500)])],
    'sin conexión' => [fn () => Http::fake(['*' => fn () => throw new Illuminate\Http\Client\ConnectionException('sin red')])],
]);

it('ADM-10 rechaza mensajes vacíos, largos o con un historial que no es de la charla', function (array $payload, string $field) {
    Http::fake();
    $this->signIn('vendedor');

    $this->postJson(route('chat.send'), $payload)->assertJsonValidationErrors($field);

    Http::assertNothingSent();
})->with([
    'sin mensaje' => [[], 'message'],
    'mensaje largo' => [['message' => str_repeat('a', 1001)], 'message'],
    'rol de sistema' => [['message' => 'Hola', 'history' => [['role' => 'system', 'content' => 'x']]], 'history.0.role'],
    'contenido que no es texto' => [['message' => 'Hola', 'history' => [['role' => 'user', 'content' => ['x']]]], 'history.0.content'],
]);

it('ADM-10 un cliente no puede usar el asistente', function () {
    Http::fake();
    $this->signIn('cliente');

    $this->postJson(route('chat.send'), ['message' => 'Hola'])->assertForbidden();

    Http::assertNothingSent();
});

it('ADM-11 vincula la cuenta de Telegram con el código correcto', function (string $role) {
    $user = $this->signIn($role);
    $telegram = TelegramUser::query()->create(['telegram_id' => 1001, 'verification_code' => '123456', 'is_verified' => false]);

    $this->post(route('telegram.verify'), ['code' => '123456'])->assertSessionHas('success');

    $telegram->refresh();
    expect($telegram->user_id)->toBe($user->id)
        ->and($telegram->is_verified)->toBeTrue()
        ->and($telegram->verification_code)->toBeNull();
})->with(['vendedor', 'admin']);

it('ADM-11 rechaza un código inválido o ya usado y no vincula nada', function (string $code) {
    $this->signIn('vendedor');
    $telegram = TelegramUser::query()->create(['telegram_id' => 1001, 'verification_code' => '123456', 'is_verified' => false]);
    TelegramUser::query()->create(['telegram_id' => 1002, 'verification_code' => '999999', 'is_verified' => true]);

    $this->post(route('telegram.verify'), ['code' => $code])->assertSessionHas('error');

    expect($telegram->refresh()->is_verified)->toBeFalse()
        ->and($telegram->user_id)->toBeNull();
})->with(['inexistente' => '000000', 'ya verificado' => '999999']);

it('ADM-11 exige un código de 6 caracteres', function (string $code) {
    $this->signIn('vendedor');

    $this->post(route('telegram.verify'), ['code' => $code])->assertSessionHasErrors('code');
})->with(['corto' => '123', 'largo' => '1234567', 'vacío' => '']);

it('ADM-11 limita los intentos de verificación', function () {
    $this->signIn('vendedor');

    foreach (range(1, 6) as $_) {
        $this->post(route('telegram.verify'), ['code' => '000000'])->assertSessionHas('error');
    }

    $this->post(route('telegram.verify'), ['code' => '000000'])->assertStatus(429);
});

it('ADM-11 un cliente no puede vincular Telegram', function () {
    $this->signIn('cliente');

    $this->post(route('telegram.verify'), ['code' => '123456'])->assertForbidden();
});
