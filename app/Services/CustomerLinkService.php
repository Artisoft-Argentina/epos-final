<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CustomerLinkService
{
    /**
     * El cliente del usuario: el que ya tiene vinculado, o el del local con su mismo email (solo si el
     * usuario ya verificó el email y es el único), o uno nuevo. Nunca le saca el cliente a otro usuario.
     * Si el usuario todavía no verificó y hay un cliente del local con su email, no crea ni vincula nada:
     * espera a la verificación y devuelve null.
     */
    public function linkOrCreateFor(User $user): ?Customer
    {
        if ($user->customer) {
            return $user->customer;
        }

        $candidates = Customer::query()
            ->whereNull('user_id')
            ->whereRaw('lower(trim(email)) = ?', [$this->normalize($user->email)])
            ->get();

        if (! $user->hasVerifiedEmail() && $candidates->isNotEmpty()) {
            return null;
        }

        if ($candidates->count() === 1) {
            return $this->link($candidates->first(), $user);
        }

        $customer = Customer::query()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'business_name' => $user->name,
            'tax_status' => 'Consumidor Final',
        ]);
        $user->setRelation('customer', $customer);

        return $customer;
    }

    /**
     * Cuando se carga o edita un cliente del local con el email de un usuario que ya lo verificó y todavía
     * no tiene cliente, los vincula. No hace nada si el cliente ya tiene usuario o hay más de un usuario.
     */
    public function linkVerifiedUserTo(Customer $customer): void
    {
        if ($customer->user_id !== null || blank($customer->email)) {
            return;
        }

        $users = User::query()
            ->whereNotNull('email_verified_at')
            ->whereDoesntHave('customer')
            ->whereRaw('lower(trim(email)) = ?', [$this->normalize($customer->email)])
            ->get();

        if ($users->count() === 1) {
            $this->link($customer, $users->first());
        }
    }

    /**
     * Vínculo manual de un administrador. Rechaza si el cliente ya tiene usuario o el usuario ya tiene cliente.
     *
     * @throws InvalidArgumentException
     */
    public function link(Customer $customer, User $user): Customer
    {
        if ($customer->user_id !== null) {
            throw new InvalidArgumentException('Ese cliente ya está vinculado a un usuario.');
        }

        if (Customer::query()->where('user_id', $user->id)->exists()) {
            throw new InvalidArgumentException('Ese usuario ya está vinculado a otro cliente.');
        }

        $customer->update(['user_id' => $user->id]);
        $user->setRelation('customer', $customer);

        return $customer;
    }

    public function unlink(Customer $customer): void
    {
        $customer->update(['user_id' => null]);
    }

    /**
     * Vincula los usuarios con los clientes que ya comparten email, solo cuando la coincidencia es única
     * de los dos lados. Devuelve cuántos vínculos creó.
     */
    public function backfill(): int
    {
        $customersByEmail = Customer::query()->whereNotNull('email')->get()->groupBy(fn (Customer $customer) => $this->normalize($customer->email));
        $usersByEmail = User::query()->get()->groupBy(fn (User $user) => $this->normalize($user->email));
        $linked = 0;

        foreach ($usersByEmail as $email => $users) {
            $candidates = $customersByEmail->get($email);

            if ($users->count() !== 1 || $candidates?->count() !== 1) {
                continue;
            }

            $customer = $candidates->first();
            $user = $users->first();

            if ($customer->user_id !== null || Customer::query()->where('user_id', $user->id)->exists()) {
                continue;
            }

            $customer->update(['user_id' => $user->id]);
            $linked++;
        }

        return $linked;
    }

    private function normalize(?string $email): string
    {
        return Str::lower(trim((string) $email));
    }
}
