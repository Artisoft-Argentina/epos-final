<?php

namespace App\Services;

use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class StockMovementService
{
    /**
     * Records a stock movement for a given stock row and updates its materialised quantity.
     *
     * The movement and the quantity change must run inside the caller's DB transaction.
     *
     * @param  Stock  $stock  The affected stock row
     * @param  string  $type  One of the StockMovement::TYPE_* constants
     * @param  int  $quantity  Absolute quantity (always positive)
     * @param  Model|null  $reference  Source document (Order, Sale, Delivery, etc.)
     * @param  string|null  $userId  Responsible user; falls back to auth()->id()
     * @param  string|null  $reason  Free text for manual adjustments
     */
    public function record(
        Stock $stock,
        string $type,
        int $quantity,
        ?Model $reference = null,
        ?string $userId = null,
        ?string $reason = null
    ): StockMovement {
        if (! array_key_exists($type, StockMovement::TYPES)) {
            throw new \InvalidArgumentException("Invalid movement type: {$type}");
        }

        $qty = abs($quantity);

        // Negative-stock guard for exits: locked read of the real balance before recording (safety net for every EXIT).
        if (in_array($type, StockMovement::EXIT_TYPES)) {
            $current = (int) Stock::whereKey($stock->id)->lockForUpdate()->value('quantity');
            if ($current < $qty) {
                throw new RuntimeException("Stock insuficiente: disponible {$current}, requerido {$qty}.");
            }
        }

        $movement = StockMovement::create([
            'stock_id' => $stock->id,
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'quantity' => abs($quantity),
            'referenceable_type' => $reference ? get_class($reference) : null,
            'referenceable_id' => $reference?->id,
            'reason' => $reason,
            'date' => now()->toDateString(),
        ]);

        // Update the materialised quantity on stocks
        if (in_array($type, StockMovement::ENTRY_TYPES)) {
            $stock->increment('quantity', abs($quantity));
        } elseif (in_array($type, StockMovement::EXIT_TYPES)) {
            $stock->decrement('quantity', abs($quantity));
        }

        return $movement;
    }
}
