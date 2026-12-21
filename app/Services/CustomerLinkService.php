<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Str;

class CustomerLinkService
{
    /**
     * El cliente del usuario: el que ya tiene vinculado, o uno del local con su mismo email que
     * todavía no tenga usuario, o uno nuevo. Nunca le saca el cliente a otro usuario.
     */
    public function linkOrCreateFor(User $user): Customer
    {
        if ($user->customer) {
            return $user->customer;
        }

        $customer = Customer::query()
            ->whereNull('user_id')
            ->whereRaw('lower(trim(email)) = ?', [$this->normalize($user->email)])
            ->first();

        if ($customer) {
            $customer->update(['user_id' => $user->id]);
            $user->setRelation('customer', $customer);

            return $customer;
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
