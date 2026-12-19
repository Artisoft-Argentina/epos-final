<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use Inertia\Inertia;

class MovimientoController extends Controller
{
    /**
     * Muestra el historial de movimientos de stock de un producto.
     */
    public function index(Product $product)
    {
        $stocks = Stock::where('product_id', $product->id)->get();
        $stock = $stocks->first();

        $calculatedQuantity = 0;

        if ($stock) {
            $movements = StockMovement::whereIn('stock_id', $stocks->pluck('id'))
                ->with(['user', 'referenceable'])
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            $calculatedQuantity = $stocks->sum(fn (Stock $each) => $each->calculatedQuantity());
            // El stock del artículo es la suma de todos sus almacenes.
            $stock->quantity = $stocks->sum('quantity');
        } else {
            $movements = StockMovement::whereNull('id')->paginate(20);
        }

        $from = request('from', 'products'); // 'products' | 'inventarios'

        return Inertia::render('Inventarios/Movimientos', [
            'articulo' => $product->load(['category', 'brand']),
            'inventario' => $stock,
            'movimientos' => $movements,
            'stockCalculado' => $calculatedQuantity,
            'tipos' => StockMovement::TYPES,
            'backUrl' => $from === 'inventarios' ? route('inventarios.index') : route('products.index'),
            'backLabel' => $from === 'inventarios' ? 'Inventarios' : 'Productos',
        ]);
    }
}
