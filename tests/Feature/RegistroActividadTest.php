<?php

use App\Models\Customer;
use App\Models\PointOfSale;
use App\Models\PriceList;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Support\BuildsBusiness;

uses(RefreshDatabase::class, BuildsBusiness::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    $this->seedBusiness();
});

/** Registros de un módulo, del más nuevo al más viejo. */
function logsOf(string $module): \Illuminate\Database\Eloquent\Collection
{
    return Activity::query()->where('log_name', $module)->latest('id')->get();
}

it('ADM-20 registra quién modificó un cliente y qué campos cambiaron', function () {
    $admin = $this->signIn('admin');
    $customer = $this->createCustomer(['phone' => '111', 'email' => 'a@example.com']);

    $this->put(route('customers.update', $customer), [
        'business_name' => $customer->business_name, 'person_type' => 'fisica', 'dni' => $customer->dni,
        'tax_status' => 'Consumidor Final', 'phone' => '222', 'email' => 'a@example.com',
    ])->assertRedirect();

    $log = logsOf('clientes')->first();

    expect($log->description)->toBe('updated')
        ->and($log->causer_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($customer->id)
        ->and($log->properties['old'])->toBe(['phone' => '111'])
        ->and($log->properties['attributes'])->toBe(['phone' => '222'])
        ->and($log->properties['label'])->toBe('Ferretería Sur');
});

it('ADM-20 no deja registro cuando se guarda sin cambiar nada', function () {
    $this->signIn('admin');
    $customer = $this->createCustomer();
    $before = Activity::query()->count();

    $customer->update(['business_name' => $customer->business_name]);

    expect(Activity::query()->count())->toBe($before);
});

it('ADM-20 registra el alta y la baja de los módulos del negocio', function (string $module, Closure $make) {
    $this->signIn('admin');

    $model = $make();
    $model->delete();

    expect(logsOf($module)->pluck('description')->all())->toContain('created')->toContain('deleted');
})->with([
    'clientes' => ['clientes', fn () => Customer::query()->create(['business_name' => 'Nuevo', 'tax_status' => 'Consumidor Final'])],
    'artículos' => ['articulos', fn () => test()->createProduct()],
    'proveedores' => ['proveedores', fn () => Supplier::query()->create(['business_name' => 'Prov SA', 'tax_id' => '30111111112', 'address' => 'Calle 1', 'phone' => '111', 'email' => 'prov@example.com'])],
    'almacenes' => ['almacenes', fn () => Warehouse::query()->create(['name' => 'Depósito 2', 'code' => 'D2'])],
    'puntos de venta' => ['puntos-venta', fn () => PointOfSale::query()->create(['name' => 'Sucursal', 'pos_number' => 7, 'warehouse_id' => Warehouse::query()->value('id')])],
    'listas de precios' => ['listas-precios', fn () => PriceList::query()->create(['name' => 'Mayorista', 'percentage' => 10])],
]);

it('ADM-20 registra el cambio de costo de un artículo con su valor anterior', function () {
    $this->signIn('admin');
    $product = $this->createProduct();
    $before = $product->cost;

    $product->update(['cost' => 999]);

    $log = logsOf('articulos')->first();
    expect($log->properties['old']['cost'])->toEqual($before)
        ->and($log->properties['attributes']['cost'])->toEqual(999);
});

it('ADM-20 una acción sin usuario queda sin causante', function () {
    $product = $this->createProduct();

    $product->update(['name' => 'Otro nombre']);

    expect(logsOf('articulos')->first()->causer_id)->toBeNull();
});

it('ADM-21 registra la alta y la edición de usuarios sin la contraseña ni el token', function () {
    $this->signIn('admin');

    $this->post(route('users.store'), [
        'name' => 'Laura Pérez', 'email' => 'laura@example.com', 'password' => 'clave-secreta-1', 'role_id' => Role::findByName('admin', 'web')->id,
    ])->assertRedirect();
    $user = User::query()->where('email', 'laura@example.com')->sole();
    $user->forceFill(['remember_token' => 'token-secreto-xyz'])->save();
    $user->update(['name' => 'Laura Gómez']);

    $raw = json_encode(Activity::query()->get()->map->properties);

    expect(logsOf('usuarios')->pluck('description')->all())->toContain('created')->toContain('updated')
        ->and(logsOf('usuarios')->first()->properties['attributes'])->toBe(['name' => 'Laura Gómez'])
        ->and($raw)->not->toContain('clave-secreta-1')->not->toContain('token-secreto-xyz')->not->toContain('$2y$');
});

it('ADM-21 registra el cambio de rol con el rol anterior y el nuevo', function () {
    $this->signIn('admin');
    $target = User::factory()->create()->assignRole('cliente');

    $this->put(route('users.update', $target), [
        'name' => $target->name, 'email' => $target->email, 'role_id' => Role::findByName('admin', 'web')->id,
    ])->assertRedirect();

    $log = logsOf('usuarios')->firstWhere('description', 'role_changed');

    expect($log)->not->toBeNull()
        ->and($log->properties['old'])->toBe(['role' => 'cliente'])
        ->and($log->properties['attributes'])->toBe(['role' => 'admin'])
        ->and($log->subject_id)->toBe($target->id);
});

it('ADM-21 registra que se cambió la contraseña sin guardarla', function () {
    $this->signIn('admin');
    $target = User::factory()->create()->assignRole('admin');

    $this->put(route('users.update', $target), [
        'name' => $target->name, 'email' => $target->email, 'role_id' => Role::findByName('admin', 'web')->id,
        'password' => 'clave-nueva-123', 'password_confirmation' => 'clave-nueva-123',
    ])->assertRedirect();

    $log = logsOf('usuarios')->firstWhere('description', 'password_changed');

    expect($log)->not->toBeNull()
        ->and($log->subject_id)->toBe($target->id)
        ->and(json_encode(Activity::query()->get()->map->properties))->not->toContain('clave-nueva-123');
});

it('ADM-22 registra los permisos que se agregan y se quitan de un rol', function () {
    $this->signIn('superadmin');
    $this->post(route('roles.store'), ['name' => 'contador', 'permissions' => ['customers.index', 'customers.show']])->assertRedirect();
    $role = Role::findByName('contador', 'web');

    $this->put(route('roles.update', $role), ['name' => 'contador', 'permissions' => ['customers.index', 'products.index']])->assertRedirect();

    $logs = logsOf('roles');
    $created = $logs->firstWhere('description', 'created');
    $changed = $logs->firstWhere('description', 'permissions_changed');

    expect($created->properties['attributes']['permissions'])->toEqualCanonicalizing(['customers.index', 'customers.show'])
        ->and($changed->properties['added'])->toBe(['products.index'])
        ->and($changed->properties['removed'])->toBe(['customers.show'])
        ->and($changed->properties['label'])->toBe('contador');
});

it('ADM-22 registra el renombre y la baja de un rol', function () {
    $this->signIn('superadmin');
    $role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);

    $this->put(route('roles.update', $role), ['name' => 'auditoria', 'permissions' => []])->assertRedirect();
    $this->delete(route('roles.destroy', $role->fresh()))->assertRedirect();

    $logs = logsOf('roles');
    $renamed = $logs->firstWhere('description', 'renamed');

    expect($renamed->properties['old'])->toBe(['name' => 'auditor'])
        ->and($renamed->properties['attributes'])->toBe(['name' => 'auditoria'])
        ->and($logs->pluck('description')->all())->toContain('deleted');
});

it('ADM-23 registra los datos de la empresa que cambian sin las claves de MercadoPago', function () {
    $this->signIn('admin');
    Setting::first()->update(['mp_access_token' => 'APP_USR-original-0001', 'mp_webhook_secret' => 'secreto-original-0001']);

    $this->post(route('empresa.store'), ['business_name' => 'Ferretería Norte SA', 'tax_status' => 'Responsable Inscripto'])->assertRedirect();
    Setting::first()->update(['mp_access_token' => 'APP_USR-nuevo-0002']);

    $log = logsOf('empresa')->firstWhere('description', 'updated');
    $raw = json_encode(Activity::query()->get()->map->properties);

    expect($log->properties['attributes']['business_name'])->toBe('Ferretería Norte SA')
        ->and($raw)->not->toContain('APP_USR')->not->toContain('secreto-original');
});

it('ADM-23 registra que se cambiaron las claves de MercadoPago sin su valor', function () {
    $admin = $this->signIn('admin');

    $this->post(route('mercadopago.update'), [
        'access_token' => 'APP_USR-token-largo-123', 'public_key' => 'APP_USR-clave-publica-1', 'ambiente' => 'sandbox',
        'webhook_secret' => 'secreto-del-aviso-1',
    ])->assertRedirect();

    $log = logsOf('empresa')->firstWhere('description', 'mercadopago_changed');
    $raw = json_encode(Activity::query()->get()->map->properties);

    expect($log)->not->toBeNull()
        ->and($log->causer_id)->toBe($admin->id)
        ->and($raw)->not->toContain('APP_USR')->not->toContain('secreto-del-aviso');
});

it('ADM-24 registra qué cliente se unió a cuál y cuánto pasó', function () {
    $admin = $this->signIn('admin');
    $keep = $this->createCustomer(['business_name' => 'Ferretería Sur']);
    $duplicate = $this->createCustomer(['business_name' => 'Ferreteria Sur SRL']);
    $this->createSale($admin, $duplicate, $this->createProduct(), 1, ['auto_delivery' => false]);

    $this->post(route('customers.merge', $keep), ['duplicate_id' => $duplicate->id])->assertRedirect();

    $log = logsOf('clientes')->firstWhere('description', 'merged');

    expect($log->subject_id)->toBe($keep->id)
        ->and($log->causer_id)->toBe($admin->id)
        ->and($log->properties['duplicate'])->toBe('Ferreteria Sur SRL')
        ->and($log->properties['sales'])->toBe(1)
        ->and($log->properties['quotes'])->toBe(0);
});

it('ADM-25 el registro filtra por módulo y por usuario y trae lo necesario para leerlo', function () {
    $admin = $this->signIn('admin');
    $this->createCustomer(['business_name' => 'Cliente Uno']);
    $this->createProduct();
    $other = $this->signIn('superadmin');
    Customer::query()->where('business_name', 'Cliente Uno')->first()->update(['phone' => '555']);

    $props = fn (array $query) => AssertableInertia::fromTestResponse($this->actingAs($admin)->get(route('activity-log.index', $query))->assertOk())->toArray()['props'];

    $byModule = $props(['module' => 'clientes']);
    $byUser = $props(['user' => $other->id]);

    expect(collect($byModule['activities']['data'])->pluck('log_name')->unique()->all())->toBe(['clientes'])
        ->and(collect($byUser['activities']['data'])->pluck('causer_id')->unique()->all())->toBe([$other->id])
        ->and($byModule['filters'])->toBe(['module' => 'clientes', 'user' => null])
        ->and(collect($byModule['modules'])->pluck('value')->all())->toContain('clientes')->toContain('articulos')
        ->and(collect($byUser['users'])->pluck('id')->all())->toContain($admin->id)->toContain($other->id)
        ->and($byModule['activities']['data'][0]['properties']['label'])->toBe('Cliente Uno');
});

it('ADM-25 un módulo o usuario inexistente no devuelve nada ni falla', function () {
    $this->signIn('admin');
    $this->createCustomer();

    $props = AssertableInertia::fromTestResponse($this->get(route('activity-log.index', ['module' => 'inventado']))->assertOk())->toArray()['props'];

    expect($props['activities']['data'])->toBe([]);
});
