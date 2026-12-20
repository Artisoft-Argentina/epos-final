<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

it('ACC-05 la clave nueva permite entrar y la vieja ya no', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ana@example.com'])->assignRole('vendedor');

    $this->post(route('password.email'), ['email' => $user->email]);
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->post(route('password.store'), [
            'token' => $notification->token, 'email' => $user->email,
            'password' => 'ClaveNueva-2026', 'password_confirmation' => 'ClaveNueva-2026',
        ])->assertSessionHasNoErrors();

        return true;
    });

    expect(Hash::check('ClaveNueva-2026', $user->fresh()->password))->toBeTrue()
        ->and(Hash::check('password', $user->fresh()->password))->toBeFalse();
    $this->post(route('login'), ['email' => $user->email, 'password' => 'ClaveNueva-2026']);
    $this->assertAuthenticated();
});

it('ACC-05 rechaza un enlace inválido y una clave que no coincide', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.store'), [
        'token' => 'token-falso', 'email' => $user->email, 'password' => 'ClaveNueva-2026', 'password_confirmation' => 'ClaveNueva-2026',
    ])->assertSessionHasErrors('email');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->post(route('password.store'), [
            'token' => $notification->token, 'email' => $user->email, 'password' => 'ClaveNueva-2026', 'password_confirmation' => 'otra',
        ])->assertSessionHasErrors('password');

        return true;
    });
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('ACC-05 un email que no existe no manda ningún enlace', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'nadie@example.com']);

    Notification::assertNothingSent();
});

it('ACC-06 al cerrar sesión las pantallas internas piden iniciar sesión', function () {
    $this->signIn('admin');
    $this->post(route('logout'))->assertRedirect('/');
    $this->flushSession();

    $this->get(route('sales.index'))->assertRedirect(route('login'));
    $this->get(route('users.index'))->assertRedirect(route('login'));
});

it('ACC-07 cambia la contraseña con la actual y la nueva sirve para entrar', function () {
    $user = $this->signIn('vendedor');

    $this->put(route('password.update'), [
        'current_password' => 'password', 'password' => 'ClaveNueva-2026', 'password_confirmation' => 'ClaveNueva-2026',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('ClaveNueva-2026', $user->fresh()->password))->toBeTrue();
});

it('ACC-07 no cambia la contraseña si la nueva no coincide o es muy corta', function (string $new, string $confirmation) {
    $user = $this->signIn('vendedor');

    $this->put(route('password.update'), [
        'current_password' => 'password', 'password' => $new, 'password_confirmation' => $confirmation,
    ])->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with(['no coincide' => ['ClaveNueva-2026', 'otra'], 'muy corta' => ['abc', 'abc']]);

it('ACC-08 guarda el nombre y el email del perfil', function () {
    $user = $this->signIn('vendedor');

    $this->patch(route('profile.update'), ['name' => 'Ana Gómez', 'email' => 'ana.gomez@example.com'])->assertSessionHasNoErrors();

    expect($user->fresh())->name->toBe('Ana Gómez')->email->toBe('ana.gomez@example.com');
});

it('ACC-08 no deja usar el email de otro usuario ni dejarlo vacío', function (string $email) {
    User::factory()->create(['email' => 'ocupado@example.com']);
    $user = $this->signIn('vendedor');
    $before = $user->email;

    $this->patch(route('profile.update'), ['name' => 'Ana', 'email' => $email])->assertSessionHasErrors('email');

    expect($user->fresh()->email)->toBe($before);
})->with(['repetido' => 'ocupado@example.com', 'vacío' => '', 'inválido' => 'no-es-email']);

it('ACC-08 un empleado no puede borrar su propia cuenta desde el perfil', function (string $role) {
    $user = $this->signIn($role);

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHas('error');

    expect(User::query()->whereKey($user->id)->exists())->toBeTrue();
    $this->assertAuthenticated();
})->with(['admin', 'vendedor']);
