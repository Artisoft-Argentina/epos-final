<?php

use App\Models\PointOfSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    $this->seedBusiness();
});

function roleId(string $name): int
{
    return Role::findByName($name, 'web')->id;
}

function userWith(string $role): User
{
    return User::factory()->create([
        'point_of_sale_id' => $role === 'vendedor' ? PointOfSale::getDefault()->id : null,
    ])->assignRole($role);
}

/** @return array<string, mixed> */
function userData(User $user, string $role): array
{
    return [
        'name' => $user->name, 'email' => $user->email, 'role_id' => roleId($role),
        'point_of_sale_id' => PointOfSale::getDefault()->id,
    ];
}

it('ADM-03 le quita el acceso al usuario cuando se le cambia el rol', function () {
    $this->signIn('admin');
    $target = userWith('admin');

    $this->actingAs($target)->get(route('users.index'))->assertOk();

    $this->actingAs(userWith('admin'))
        ->put(route('users.update', $target), userData($target, 'vendedor'))
        ->assertRedirect(route('users.index'));

    $this->actingAs($target->fresh())->get(route('users.index'))->assertForbidden();
    expect($target->fresh()->getRoleNames()->all())->toBe(['vendedor']);
});

it('ADM-03 elimina a otro usuario', function () {
    $this->signIn('admin');
    $target = userWith('vendedor');

    $this->delete(route('users.destroy', $target))->assertRedirect(route('users.index'));

    expect(User::query()->whereKey($target->id)->exists())->toBeFalse();
});

it('ADM-04 aplica el cambio de permisos a quienes tienen el rol', function () {
    $seller = userWith('vendedor');
    $this->actingAs($seller)->get(route('users.index'))->assertForbidden();

    $this->signIn('superadmin');
    $role = Role::findByName('vendedor', 'web');
    $this->put(route('roles.update', $role), ['name' => 'vendedor', 'permissions' => ['users.index']])
        ->assertRedirect(route('roles.index'));

    $this->actingAs($seller->fresh())->get(route('users.index'))->assertOk();
});

it('ADM-12 no deja a un administrador manejar el rol superadmin', function (string $route) {
    $admin = $this->signIn('admin');
    $boss = userWith('superadmin');
    $other = userWith('vendedor');

    $response = match ($route) {
        'users.store' => $this->post(route($route), ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password1', 'role_id' => roleId('superadmin')]),
        'users.update-self' => $this->put(route('users.update', $other), userData($other, 'superadmin')),
        'users.update-boss' => $this->put(route('users.update', $boss), userData($boss, 'admin')),
        'users.destroy' => $this->delete(route('users.destroy', $boss)),
    };

    $response->assertForbidden();
    expect($other->fresh()->hasRole('superadmin'))->toBeFalse()
        ->and($boss->fresh()->hasRole('superadmin'))->toBeTrue()
        ->and(User::query()->where('email', 'x@example.com')->exists())->toBeFalse();
})->with([
    'crear un superadministrador' => ['users.store'],
    'darle el rol a otro usuario' => ['users.update-self'],
    'editar a un superadministrador' => ['users.update-boss'],
    'eliminar a un superadministrador' => ['users.destroy'],
]);

it('ADM-12 deja al superadministrador crear otro superadministrador', function () {
    $this->signIn('superadmin');

    $this->post(route('users.store'), ['name' => 'Otro', 'email' => 'otro@example.com', 'password' => 'password1', 'role_id' => roleId('superadmin')])
        ->assertRedirect(route('users.index'));

    expect(User::query()->where('email', 'otro@example.com')->sole()->hasRole('superadmin'))->toBeTrue();
});

it('ADM-13 no deja dar permisos que uno no tiene', function () {
    $this->signIn('admin');
    $admin = Role::findByName('admin', 'web');
    $mine = $admin->permissions()->pluck('name')->all();
    $foreign = Permission::query()->whereNotIn('name', $mine)->value('name');
    expect($foreign)->not->toBeNull();

    $this->post(route('roles.store'), ['name' => 'contador', 'permissions' => [$mine[0], $foreign]])->assertForbidden();
    expect(Role::query()->where('name', 'contador')->exists())->toBeFalse();

    $this->put(route('roles.update', $admin), ['name' => 'admin', 'permissions' => [...$mine, $foreign]])->assertForbidden();
    expect($admin->permissions()->pluck('name')->all())->not->toContain($foreign);
});

it('ADM-13 deja dar los permisos que uno tiene y al superadministrador todos', function () {
    $mine = Role::findByName('admin', 'web')->permissions()->pluck('name')->all();
    $foreign = Permission::query()->whereNotIn('name', $mine)->value('name');

    $this->signIn('admin');
    $this->post(route('roles.store'), ['name' => 'contador', 'permissions' => [$mine[0]]])->assertRedirect(route('roles.index'));

    $this->signIn('superadmin');
    $this->post(route('roles.store'), ['name' => 'auditor', 'permissions' => [$mine[0], $foreign]])->assertRedirect(route('roles.index'));

    expect(Role::findByName('auditor', 'web')->permissions()->pluck('name')->all())->toContain($foreign);
});

it('ADM-14 no deja eliminarse a sí mismo', function () {
    $only = $this->signIn('superadmin');

    $this->delete(route('users.destroy', $only))->assertSessionHas('error');
    expect(User::query()->whereKey($only->id)->exists())->toBeTrue();

    $admin = $this->signIn('admin');
    $this->delete(route('users.destroy', $admin))->assertSessionHas('error');
    expect(User::query()->whereKey($admin->id)->exists())->toBeTrue();

    $second = userWith('superadmin');
    $this->actingAs($only)->delete(route('users.destroy', $second))->assertRedirect(route('users.index'));
    expect(User::query()->whereKey($second->id)->exists())->toBeFalse();
});

it('ADM-15 no deja cambiarse el propio rol', function () {
    $boss = $this->signIn('superadmin');

    $this->put(route('users.update', $boss), userData($boss, 'admin'))->assertSessionHas('error');
    expect($boss->fresh()->hasRole('superadmin'))->toBeTrue();

    $second = userWith('superadmin');
    $this->put(route('users.update', $second), userData($second, 'admin'))->assertRedirect(route('users.index'));
    expect($second->fresh()->hasRole('admin'))->toBeTrue();

    $this->actingAs($second->fresh());
    $this->put(route('users.update', $boss), userData($boss, 'admin'))->assertForbidden();

    $this->actingAs($boss);
    $third = userWith('superadmin');
    $this->put(route('users.update', $third), userData($third, 'vendedor'))->assertRedirect(route('users.index'));
    expect(User::role('superadmin')->count())->toBe(1);
});

it('ADM-16 no deja renombrar ni eliminar los roles de fábrica ni un rol con usuarios', function () {
    $this->signIn('superadmin');

    foreach (['superadmin', 'admin', 'vendedor', 'cliente'] as $name) {
        $role = Role::findByName($name, 'web');
        $this->put(route('roles.update', $role), ['name' => 'otro-'.$name, 'permissions' => []])->assertSessionHas('error');
        $this->delete(route('roles.destroy', $role))->assertSessionHas('error');
        expect(Role::query()->where('name', $name)->exists())->toBeTrue();
    }

    $custom = Role::create(['name' => 'contador', 'guard_name' => 'web']);
    userWith('cliente')->assignRole($custom);
    $this->delete(route('roles.destroy', $custom))->assertSessionHas('error');
    expect(Role::query()->where('name', 'contador')->exists())->toBeTrue();

    $empty = Role::create(['name' => 'auditor', 'guard_name' => 'web']);
    $this->put(route('roles.update', $empty), ['name' => 'auditoria', 'permissions' => []])->assertRedirect(route('roles.index'));
    $this->delete(route('roles.destroy', $empty->fresh()))->assertRedirect(route('roles.index'));
    expect(Role::query()->whereIn('name', ['auditor', 'auditoria'])->exists())->toBeFalse();
});
