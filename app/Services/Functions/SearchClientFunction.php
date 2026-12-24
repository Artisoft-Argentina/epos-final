<?php

namespace App\Services\Functions;

use App\Models\Customer;
use App\Models\User;

class SearchClientFunction
{
    public static function execute(array $params, User $user): array
    {
        if (! $user->can('customers.index')) {
            return ['success' => false, 'message' => 'No tenés permiso para buscar clientes.'];
        }

        $query = $params['query'] ?? '';

        // Buscar sin acentos para mayor flexibilidad
        $customers = Customer::where('business_name', 'like', "%{$query}%")
            ->orWhere('tax_id', 'like', "%{$query}%")
            ->orWhereRaw("LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(business_name, 'á', 'a'), 'é', 'e'), 'í', 'i'), 'ó', 'o'), 'ú', 'u')) LIKE ?", ['%'.strtr(mb_strtolower($query), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']).'%'])
            ->limit(5)
            ->get(['id', 'business_name', 'tax_id', 'email']);

        if ($customers->isEmpty()) {
            return [
                'success' => false,
                'message' => "No se encontraron clientes con '{$query}'",
            ];
        }

        return [
            'success' => true,
            'clientes' => $customers->map(fn ($c) => [
                'id' => $c->id,
                'nombre' => $c->business_name,
                'documento' => $c->tax_id,
                'email' => $c->email,
            ])->toArray(),
        ];
    }

    public static function definition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'search_client',
                'description' => 'Busca clientes por nombre o documento único',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Nombre o documento del cliente a buscar',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];
    }
}
