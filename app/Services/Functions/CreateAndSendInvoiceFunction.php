<?php

namespace App\Services\Functions;

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;

class CreateAndSendInvoiceFunction
{
    public static function execute(array $params, User $user): array
    {
        $steps = [];

        foreach (['customers.index' => 'buscar clientes', 'ventas.store' => 'crear ventas', 'afip.authorize' => 'autorizar facturas'] as $permission => $action) {
            if (! $user->can($permission)) {
                return ['success' => false, 'message' => "No tenés permiso para {$action}.", 'steps' => $steps];
            }
        }

        try {
            // Paso 1: Buscar cliente
            $steps[] = 'Buscando cliente...';
            $customerTerm = $params['customer'] ?? null;
            if (! $customerTerm) {
                return [
                    'success' => false,
                    'message' => 'Debe especificar el cliente',
                    'steps' => $steps,
                ];
            }

            $customer = Customer::where('business_name', 'LIKE', "%{$customerTerm}%")
                ->orWhere('tax_id', 'LIKE', "%{$customerTerm}%")
                ->first();

            if (! $customer) {
                return ['success' => false, 'message' => "Cliente '{$customerTerm}' no encontrado", 'steps' => $steps];
            }
            $steps[] = "✓ Cliente encontrado: {$customer->business_name}";

            // Paso 2: Buscar productos
            $steps[] = 'Buscando productos...';
            $items = [];
            foreach ($params['products'] as $prod) {
                $product = Product::where('name', 'LIKE', "%{$prod['name']}%")
                    ->orWhere('sku', 'LIKE', "%{$prod['name']}%")
                    ->first();

                if (! $product) {
                    return ['success' => false, 'message' => "Producto '{$prod['name']}' no encontrado", 'steps' => $steps];
                }

                $items[] = [
                    'product_id' => $product->id,
                    'quantity' => $prod['quantity'] ?? 1,
                ];
                $steps[] = "✓ Producto encontrado: {$product->name} x{$prod['quantity']}";
            }

            // Paso 3: Crear venta
            $steps[] = 'Creando factura...';
            $saleResult = CreateSaleFunction::execute([
                'customer_id' => $customer->id,
                'items' => $items,
            ], $user);

            if (! $saleResult['success']) {
                return [
                    'success' => false,
                    'message' => $saleResult['message'],
                    'steps' => $steps,
                ];
            }
            $steps[] = "✓ Factura #{$saleResult['numero']} creada. Total: \${$saleResult['total']}";

            // Paso 4: Autorizar en AFIP
            $steps[] = 'Autorizando en AFIP...';
            $authorizeFunction = new AuthorizeInvoiceFunction;
            $afipResult = $authorizeFunction->execute([
                'sale_id' => $saleResult['sale_id'],
                'send_email' => true,
            ], $user);

            if (! $afipResult['success']) {
                return [
                    'success' => false,
                    'message' => $afipResult['message'],
                    'steps' => $steps,
                    'sale_id' => $saleResult['sale_id'],
                    'factura_creada' => true,
                ];
            }
            $steps[] = "✓ Autorizada en AFIP. CAE: {$afipResult['cae']}";

            // Paso 5: Email
            if ($afipResult['email_enviado'] ?? false) {
                $steps[] = "✓ Email enviado a {$customer->email}";
            } else {
                $steps[] = '⚠ No se pudo enviar el email';
            }

            return [
                'success' => true,
                'sale_id' => $saleResult['sale_id'],
                'numero' => $saleResult['numero'],
                'customer' => $customer->business_name,
                'total' => $saleResult['total'],
                'cae' => $afipResult['cae'],
                'email_enviado' => $afipResult['email_enviado'] ?? false,
                'steps' => $steps,
                'message' => "Proceso completado: Factura #{$saleResult['numero']} creada, autorizada (CAE: {$afipResult['cae']}) y enviada a {$customer->email}",
            ];

        } catch (\Exception $e) {
            $steps[] = "✗ Error: {$e->getMessage()}";

            return [
                'success' => false,
                'message' => 'Error en el proceso: '.$e->getMessage(),
                'steps' => $steps,
            ];
        }
    }

    public static function definition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'create_and_send_invoice',
                'description' => 'Proceso completo: crea una factura, la autoriza en AFIP y la envía por email al cliente. Todo en un solo paso.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'customer' => [
                            'type' => 'string',
                            'description' => 'Nombre o CUIT del cliente',
                        ],
                        'products' => [
                            'type' => 'array',
                            'description' => 'Lista de productos a facturar',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => [
                                        'type' => 'string',
                                        'description' => 'Nombre o código del producto',
                                    ],
                                    'quantity' => [
                                        'type' => 'integer',
                                        'description' => 'Cantidad (default: 1)',
                                    ],
                                ],
                                'required' => ['name'],
                            ],
                        ],
                    ],
                    'required' => ['customer', 'products'],
                ],
            ],
        ];
    }
}
