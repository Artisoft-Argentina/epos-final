<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    public const ACTIVITY_LOG = 'usuarios';

    /** Campos que se registran: nunca contraseñas, tokens ni claves. */
    public const ACTIVITY_FIELDS = ['name', 'email', 'point_of_sale_id'];

    use HasFactory, HasRoles, HasUuids, Notifiable, RecordsActivity;

    protected $fillable = [
        'name',
        'email',
        'password',
        'point_of_sale_id',
    ];

    protected $appends = ['role_id'];

    public function getRoleIdAttribute(): ?int
    {
        return $this->roles->first()?->id;
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Customer::class);
    }

    public function primaryRole()
    {
        return $this->roles->first();
    }

    public function pointOfSale()
    {
        return $this->belongsTo(PointOfSale::class);
    }

    /** Roles de fábrica: otros permisos y pantallas dependen de su nombre. */
    public const SYSTEM_ROLES = ['superadmin', 'admin', 'vendedor', 'cliente'];

    public function isVendedor(): bool
    {
        return $this->primaryRole()?->name === 'vendedor';
    }

    public function isAdmin(): bool
    {
        return in_array($this->primaryRole()?->name, ['admin', 'superadmin'], true);
    }

    /**
     * Al cliente se le muestran los datos del Customer que tiene su email, así que
     * debe confirmar que es suyo. A los empleados los da de alta un administrador.
     */
    public function hasVerifiedEmail(): bool
    {
        if ($this->email_verified_at !== null) {
            return true;
        }

        return $this->roles->isNotEmpty() && ! $this->hasRole('cliente');
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function activityLabel(): string
    {
        return (string) $this->name;
    }
}
