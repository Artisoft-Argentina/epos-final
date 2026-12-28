<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeliveryService
{
    public function __construct(private StockMovementService $stockMovementService) {}

    /**
     * Crea una Delivery. Si status=delivered, descuenta stock del almacén indicado.
     * Devuelve la Delivery creada.
     */
    public function create(
        Sale $sale,
        string $productId,
        int $quantity,
        string $warehouseId,
        string $status,
        ?Carbon $deliveryDate = null,
        ?string $notes = null,
        ?string $userId = null,
    ): Delivery {
        return DB::transaction(function () use ($sale, $productId, $quantity, $warehouseId, $status, $deliveryDate, $notes, $userId) {
            $delivery = Delivery::create([
                'sale_id' => $sale->id,
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'quantity' => $quantity,
                'delivery_date' => $deliveryDate ?? now(),
                'notes' => $notes,
                'status' => $status,
                'actual_delivery_date' => $status === Delivery::STATUS_DELIVERED ? now() : null,
                'delivered_by_user_id' => $status === Delivery::STATUS_DELIVERED ? $userId : null,
            ]);

            if ($status === Delivery::STATUS_DELIVERED) {
                $this->descontar($delivery, $warehouseId);
            }

            return $delivery;
        });
    }

    /**
     * Marca una Delivery pendiente como entregada y descuenta stock. Rechaza la
     * que supera lo que falta entregar de la venta. Toma lock sobre la venta y la
     * fila, y exige estado PENDING, para evitar el doble descuento por doble submit
     * o concurrencia. Idempotente si ya está entregada.
     *
     * @param  int|null  $shownQuantity  la cantidad que vio quien confirma; si cambió, se rechaza
     */
    public function markDelivered(Delivery $delivery, string $warehouseId, string $userId, ?int $shownQuantity = null): void
    {
        DB::transaction(function () use ($delivery, $warehouseId, $userId, $shownQuantity) {
            $sale = Sale::lockForUpdate()->find($delivery->sale_id);

            /** @var Delivery $delivery */
            $delivery = Delivery::lockForUpdate()->findOrFail($delivery->id);

            if ($delivery->status !== Delivery::STATUS_PENDING) {
                // Ya entregada -> idempotente; cancelada -> no se puede entregar.
                if ($delivery->isDelivered()) {
                    return;
                }
                throw new RuntimeException('La entrega no está pendiente y no puede marcarse como entregada.');
            }

            if ($shownQuantity !== null && $shownQuantity !== $delivery->quantity) {
                throw new RuntimeException("La entrega cambió: ahora es de {$delivery->quantity}. Revisala y volvé a confirmar.");
            }

            $remaining = $sale ? $this->remainingToDeliver($sale, $delivery->product_id) : $delivery->quantity;

            if ($delivery->quantity > $remaining) {
                throw new RuntimeException($remaining > 0
                    ? "Esta entrega es de {$delivery->quantity}, pero solo falta entregar {$remaining}. Registrá la entrega desde la venta."
                    : 'Ya se entregó todo lo vendido de este artículo. Cancelá esta entrega pendiente.');
            }

            $delivery->update([
                'warehouse_id' => $warehouseId,
                'status' => Delivery::STATUS_DELIVERED,
                'actual_delivery_date' => now(),
                'delivered_by_user_id' => $userId,
            ]);

            $this->descontar($delivery, $warehouseId);
        });
    }

    /** Lo vendido de un artículo que todavía no se entregó. */
    public function remainingToDeliver(Sale $sale, string $productId): int
    {
        $sold = (int) $sale->products()->withTrashed()->where('products.id', $productId)->sum('sale_products.quantity');
        $delivered = (int) $sale->deliveries()->delivered()->where('product_id', $productId)->sum('quantity');

        return max(0, $sold - $delivered);
    }

    /**
     * Ajusta las entregas pendientes de un artículo a lo que falta entregar,
     * empezando por las del almacén desde el que salió la mercadería. La que
     * queda en cero se elimina. Se llama con la venta bloqueada.
     */
    public function settlePending(Sale $sale, string $productId, string $warehouseId): void
    {
        $pending = $sale->deliveries()->pending()->where('product_id', $productId)->lockForUpdate()->get()
            ->sortBy(fn (Delivery $delivery) => [$delivery->warehouse_id !== $warehouseId, $delivery->delivery_date]);

        $excess = $pending->sum('quantity') - $this->remainingToDeliver($sale, $productId);

        foreach ($pending as $delivery) {
            if ($excess <= 0) {
                break;
            }

            $taken = min($excess, $delivery->quantity);
            $excess -= $taken;

            if ($taken === $delivery->quantity) {
                $delivery->delete();
            } else {
                $delivery->update(['quantity' => $delivery->quantity - $taken]);
            }
        }
    }

    /**
     * Revierte una entrega ya entregada: suma stock al almacén original (TYPE_RETURN).
     */
    public function revert(Delivery $delivery, string $reason): void
    {
        if (! $delivery->isDelivered()) {
            return;
        }

        DB::transaction(function () use ($delivery, $reason) {
            $stock = $this->lockedStock($delivery->product_id, $delivery->warehouse_id);

            $this->stockMovementService->record(
                $stock,
                StockMovement::TYPE_RETURN,
                $delivery->quantity,
                $delivery,
                null,
                $reason
            );

            $delivery->update(['status' => Delivery::STATUS_CANCELLED]);
        });
    }

    /**
     * Elimina una entrega. Si ya estaba entregada, devuelve el stock y lo que
     * vuelve a faltar queda pendiente en el mismo almacén.
     */
    public function delete(Delivery $delivery): void
    {
        DB::transaction(function () use ($delivery) {
            $sale = Sale::lockForUpdate()->find($delivery->sale_id);

            /** @var Delivery $delivery */
            $delivery = Delivery::lockForUpdate()->findOrFail($delivery->id);
            $wasDelivered = $delivery->isDelivered();

            $this->revert($delivery, 'Reversión por eliminación de entrega');
            $delivery->delete();

            if ($wasDelivered && $sale && ! $sale->isCancelled()) {
                $this->restorePending($sale, $delivery);
            }
        });
    }

    /** Vuelve a dejar pendiente lo que se había entregado, sin superar lo que falta entregar. */
    private function restorePending(Sale $sale, Delivery $reverted): void
    {
        $pending = $sale->deliveries()->pending()->where('product_id', $reverted->product_id)->lockForUpdate()->get();
        $missing = min($reverted->quantity, $this->remainingToDeliver($sale, $reverted->product_id) - $pending->sum('quantity'));

        if ($missing <= 0) {
            return;
        }

        $sameWarehouse = $pending->firstWhere('warehouse_id', $reverted->warehouse_id);

        if ($sameWarehouse) {
            $sameWarehouse->update(['quantity' => $sameWarehouse->quantity + $missing]);

            return;
        }

        $this->create($sale, $reverted->product_id, $missing, $reverted->warehouse_id, Delivery::STATUS_PENDING, notes: 'Pendiente por reversión de entrega');
    }

    private function descontar(Delivery $delivery, string $warehouseId): void
    {
        $stock = $this->lockedStock($delivery->product_id, $warehouseId);

        if ($stock->quantity < $delivery->quantity) {
            $productName = $delivery->product?->name ?? "ID {$delivery->product_id}";
            $warehouseName = $delivery->warehouse?->name ?? "ID {$warehouseId}";

            throw new RuntimeException(
                "Stock insuficiente para entregar \"{$productName}\" desde el almacén \"{$warehouseName}\". Disponible: {$stock->quantity}, requerido: {$delivery->quantity}."
            );
        }

        $this->stockMovementService->record(
            $stock,
            StockMovement::TYPE_DELIVERY_EXIT,
            $delivery->quantity,
            $delivery
        );
    }

    /**
     * Obtiene (o crea) la fila de stock producto+almacén con lockForUpdate.
     * Maneja la carrera de creación concurrente: si otra transacción crea la
     * fila primero (viola el unique product+warehouse), la re-selecciona.
     */
    private function lockedStock(string $productId, string $warehouseId): Stock
    {
        $stock = Stock::lockForUpdate()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if ($stock) {
            return $stock;
        }

        try {
            Stock::forProductInWarehouse($productId, $warehouseId);
        } catch (QueryException $e) {
            // Otra transacción creó la fila en paralelo; la tomamos abajo con lock.
        }

        return Stock::lockForUpdate()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->firstOrFail();
    }
}
