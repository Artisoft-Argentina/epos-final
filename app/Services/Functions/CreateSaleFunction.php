<?php

namespace App\Services\Functions;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\InvoiceNumberService;
use Illuminate\Support\Facades\DB;

class CreateSaleFunction
{
    public static function execute(array $params, User $user): array
    {
        if (! $user->can('ventas.store')) {
            return ['success' => false, 'message' => 'No tenés permiso para crear ventas.'];
        }

        try {
            $customerId = $params['customer_id'] ?? null;
            $items = $params['items'] ?? [];

            if (! $customerId || empty($items)) {
                return [
                    'success' => false,
                    'message' => 'Faltan datos: cliente_id e items son requeridos',
                ];
            }

            $customer = Customer::find($customerId);
            if (! $customer) {
                return ['success' => false, 'message' => "Cliente con ID {$customerId} no encontrado"];
            }

            DB::beginTransaction();

            $subtotal = 0;
            $productsData = [];

            foreach ($items as $item) {
                $product = Product::with('stock')->find($item['product_id'] ?? null);
                if (! $product) {
                    DB::rollBack();

                    return ['success' => false, 'message' => "Producto con ID {$item['product_id']} no encontrado"];
                }

                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                $price = $product->sale_price;
                $itemTotal = $quantity * $price;
                $subtotal += $itemTotal;

                $productsData[$product->id] = [
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'subtotal' => $itemTotal,
                    'name' => $product->name,
                    'sku' => $product->sku ?? '',
                    'unit' => $product->unit ?? 'UN',
                    'tax_rate' => 21,
                    'discount' => 0,
                ];
            }

            $pos = ($user->point_of_sale_id ? PointOfSale::find($user->point_of_sale_id) : null) ?? PointOfSale::getDefault();
            if (! $pos) {
                DB::rollBack();

                return ['success' => false, 'message' => 'No hay un punto de venta configurado.'];
            }
            $letter = Sale::resolveVoucherLetter($customer, Setting::first());
            $invoiceNumber = app(InvoiceNumberService::class)->next($pos, $letter);

            $sale = Sale::create([
                'customer_id' => $customerId,
                'user_id' => $user->id,
                'tax_id' => $customer->tax_id,
                'date' => now()->format('Y-m-d'),
                'voucher_letter' => $letter,
                'pos_number' => $pos->pos_number,
                'invoice_number' => $invoiceNumber,
                'discount' => 0,
                'surcharge' => 0,
                'additional_discount' => 0,
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'payment_status' => \App\Enums\PaymentStatus::Pending,
                'sale_condition' => \App\Enums\SaleCondition::Cash,
                'point_of_sale_id' => $pos->id,
                'warehouse_id' => $pos->warehouse_id,
            ]);

            $sale->products()->attach($productsData);

            $deliveryService = app(DeliveryService::class);
            foreach ($productsData as $productId => $data) {
                $deliveryService->create(
                    $sale,
                    $productId,
                    (int) $data['quantity'],
                    $pos->warehouse_id,
                    Delivery::STATUS_PENDING,
                    now(),
                    'Entrega pendiente - Venta por bot Telegram',
                );
            }

            DB::commit();

            return [
                'success' => true,
                'sale_id' => $sale->id,
                'numero' => $invoiceNumber,
                'customer' => $customer->business_name,
                'total' => $sale->total,
                'message' => "Factura {$letter} #{$invoiceNumber} creada exitosamente para {$customer->business_name}. Total: \${$sale->total}",
            ];

        } catch (\Exception $e) {
            DB::rollBack();

            return [
                'success' => false,
                'message' => 'Error al crear factura: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Parámetro de lista de productos a facturar, compartido con la factura en un solo paso.
     *
     * @param  array<string, array<string, string>>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    public static function lineItemsSchema(array $properties, array $required): array
    {
        return [
            'type' => 'array',
            'description' => 'Lista de productos a facturar',
            'items' => ['type' => 'object', 'properties' => $properties, 'required' => $required],
        ];
    }

    /** @return array<string, string> */
    public static function quantitySchema(): array
    {
        return ['type' => 'integer', 'description' => 'Cantidad (por defecto 1)'];
    }

    public static function definition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'create_sale',
                'description' => 'Crea una nueva venta/factura con los productos especificados para un cliente',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'customer_id' => [
                            'type' => 'integer',
                            'description' => 'ID del cliente (usar search_client primero para obtenerlo)',
                        ],
                        'items' => self::lineItemsSchema([
                            'product_id' => ['type' => 'integer', 'description' => 'ID del producto'],
                            'quantity' => self::quantitySchema(),
                        ], ['product_id', 'quantity']),
                    ],
                    'required' => ['customer_id', 'items'],
                ],
            ],
        ];
    }
}
