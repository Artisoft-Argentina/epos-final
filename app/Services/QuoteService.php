<?php

namespace App\Services;

use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QuoteService
{
    public function __construct(private readonly SaleService $saleService) {}

    /**
     * Convierte el presupuesto en una venta a crédito, con el mismo circuito que una venta común
     * (numeración del punto de venta, almacén, entregas pendientes y piso de precio).
     * Con el presupuesto bloqueado, un segundo intento ve que ya tiene venta y se rechaza.
     */
    public function convertToSale(Quote $quote, User $user): Sale
    {
        return DB::transaction(function () use ($quote, $user) {
            /** @var Quote $quote */
            $quote = Quote::lockForUpdate()->findOrFail($quote->id);

            if ($quote->sale_id) {
                throw new RuntimeException("El presupuesto #{$quote->quote_number} ya se convirtió en venta.");
            }

            $quote->load('products');

            $sale = $this->saleService->create([
                'customer_id' => $quote->customer_id,
                'surcharge' => $quote->surcharge ?? 0,
                'items' => $quote->products->map(fn ($product) => [
                    'product_id' => $product->id,
                    'quantity' => $product->pivot->quantity,
                    'price' => $product->pivot->unit_price,
                ])->all(),
            ], $user);

            $quote->update(['sale_id' => $sale->id]);

            return $sale;
        });
    }
}
