<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CustomerMergeService
{
    /** Datos de contacto y fiscales que el cliente que se conserva toma del duplicado si no los tenía. */
    private const FILLABLE_FROM_DUPLICATE = [
        'fantasy_name', 'tax_id', 'dni', 'phone', 'cellphone', 'email', 'address', 'zip_code',
        'city_id', 'state_id', 'fiscal_name', 'fiscal_address',
    ];

    /**
     * Une el duplicado en el cliente que se conserva: le pasa las ventas, los presupuestos y el crédito,
     * le completa los datos que le faltaban y lo hereda como usuario de la tienda si solo el duplicado lo tenía.
     * El duplicado queda dado de baja (no se borra de la base).
     *
     * @throws InvalidArgumentException
     */
    public function merge(Customer $keep, Customer $duplicate): Customer
    {
        if ($keep->is($duplicate)) {
            throw new InvalidArgumentException('No se puede unir un cliente consigo mismo.');
        }

        return DB::transaction(function () use ($keep, $duplicate) {
            [$keep, $duplicate] = $this->lockBoth($keep, $duplicate);

            if ($keep->user_id !== null && $duplicate->user_id !== null) {
                throw new InvalidArgumentException('Los dos clientes tienen un usuario de la tienda: desvinculá uno antes de unirlos.');
            }

            $userId = $keep->user_id ?? $duplicate->user_id;
            $duplicate->update(['user_id' => null, 'active' => false]);

            $keep->fill(collect(self::FILLABLE_FROM_DUPLICATE)
                ->filter(fn (string $field) => blank($keep->{$field}) && filled($duplicate->{$field}))
                ->mapWithKeys(fn (string $field) => [$field => $duplicate->{$field}])
                ->all());
            $keep->user_id = $userId;
            $keep->credit = round((float) $keep->credit + (float) $duplicate->credit, 2);
            $keep->save();

            $sales = $duplicate->sales()->update(['customer_id' => $keep->id]);
            $quotes = $duplicate->quotes()->update(['customer_id' => $keep->id]);
            $duplicate->delete();

            ActivityRecorder::record('clientes', 'merged', $keep, [
                'label' => $keep->business_name,
                'duplicate' => $duplicate->business_name,
                'sales' => $sales,
                'quotes' => $quotes,
            ]);

            return $keep;
        });
    }

    /**
     * Bloquea los dos clientes siempre en el mismo orden, para que dos uniones simultáneas no se crucen.
     *
     * @return array{0: Customer, 1: Customer}
     */
    private function lockBoth(Customer $keep, Customer $duplicate): array
    {
        $locked = Customer::query()->whereIn('id', [$keep->id, $duplicate->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        if ($locked->count() !== 2) {
            throw new InvalidArgumentException('Uno de los clientes ya no existe.');
        }

        return [$locked[$keep->id], $locked[$duplicate->id]];
    }
}
