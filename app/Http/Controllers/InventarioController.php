<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\MovimientoService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InventarioController extends Controller
{
    public function __construct(private MovimientoService $movimientoService) {}

    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');

        $query = Stock::with(['product', 'warehouse']);
        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        $inventarios = $query->get()->map(function ($stock) {
            $stock->calculated_quantity = $stock->calculatedQuantity();

            return $stock;
        });

        return Inertia::render('Inventarios/Index', [
            'inventarios' => $inventarios,
            'warehouses' => Warehouse::active()->orderBy('is_default', 'desc')->orderBy('name')->get(),
            'selected_warehouse_id' => $warehouseId,
        ]);
    }

    public function create()
    {
        return Inertia::render('Inventarios/Create', [
            'articulos' => Product::all(),
            'warehouses' => Warehouse::active()->orderBy('is_default', 'desc')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'quantity' => 'required|integer|min:0',
            'product_id' => 'required|exists:products,id',
            'warehouse_id' => 'nullable|exists:warehouses,id',
        ]);

        $warehouseId = $request->warehouse_id ?? Warehouse::isDefault()->value('id');

        $stock = Stock::forProductInWarehouse($request->product_id, $warehouseId);

        if ($request->quantity > 0) {
            $this->movimientoService->registrar(
                $stock,
                StockMovement::TYPE_ADJUSTMENT_ENTRY,
                $request->quantity,
                null, null,
                'Stock inicial al crear inventario'
            );
        }

        return redirect()->route('inventarios.index')->with('success', 'Inventario creado exitosamente');
    }

    public function show(Stock $inventario)
    {
        return redirect()->route('products.movements', $inventario->product_id);
    }

    public function edit(Stock $inventario)
    {
        return Inertia::render('Inventarios/Edit', [
            'inventario' => $inventario,
            'articulos' => Product::all(),
        ]);
    }

    public function update(Request $request, Stock $inventario)
    {
        $request->validate([
            'quantity' => 'required|integer|min:0',
            'product_id' => 'required|exists:products,id',
        ]);

        // El artículo de un registro no cambia (sus movimientos son de ese artículo);
        // quantity solo se toca via movimiento.
        $diff = $request->quantity - $inventario->quantity;

        if ($diff > 0) {
            $this->movimientoService->registrar(
                $inventario, StockMovement::TYPE_ADJUSTMENT_ENTRY,
                $diff, null, null, 'Ajuste manual de inventario (+'.$diff.')'
            );
        } elseif ($diff < 0) {
            $this->movimientoService->registrar(
                $inventario, StockMovement::TYPE_ADJUSTMENT_EXIT,
                abs($diff), null, null, 'Ajuste manual de inventario ('.$diff.')'
            );
        }

        return redirect()->route('inventarios.index')->with('success', 'Inventario actualizado exitosamente');
    }

    public function destroy(Stock $inventario)
    {
        if ($inventario->quantity > 0) {
            return back()->with('error', 'No se puede eliminar un registro con stock. Ajustalo a cero primero.');
        }

        $inventario->delete();

        return redirect()->route('inventarios.index')->with('success', 'Inventario eliminado exitosamente');
    }

    public function adjust(Request $request, Stock $inventario)
    {
        $request->validate([
            'quantity' => 'required|integer|not_in:0',
            'reason' => 'required|string|max:255',
        ]);

        $quantity = (int) $request->quantity;

        if ($quantity > 0) {
            $this->movimientoService->registrar(
                $inventario, StockMovement::TYPE_ADJUSTMENT_ENTRY,
                $quantity, null, null, $request->reason
            );
        } else {
            if ($inventario->quantity < abs($quantity)) {
                return back()->with('error', 'Stock insuficiente para realizar el ajuste.');
            }
            $this->movimientoService->registrar(
                $inventario, StockMovement::TYPE_ADJUSTMENT_EXIT,
                abs($quantity), null, null, $request->reason
            );
        }

        return back()->with('success', "Ajuste aplicado a '{$inventario->product->name}' exitosamente.");
    }

    public function reconcile(Stock $inventario)
    {
        $diff = $inventario->reconciliationDiff();

        if ($diff === 0) {
            return back()->with('info', 'El inventario ya está conciliado.');
        }

        if ($diff > 0) {
            // Faltan unidades en la columna materializada
            $this->movimientoService->registrar(
                $inventario, StockMovement::TYPE_RECONCILIATION_ENTRY,
                $diff, null, null, 'Conciliación: ajuste positivo de '.$diff.' unidades'
            );
        } else {
            // Sobran unidades en la columna materializada
            $this->movimientoService->registrar(
                $inventario, StockMovement::TYPE_RECONCILIATION_EXIT,
                abs($diff), null, null, 'Conciliación: ajuste negativo de '.abs($diff).' unidades'
            );
        }

        return back()->with('success', "Inventario de '{$inventario->product->name}' conciliado exitosamente.");
    }

    public function reconcileAll()
    {
        $stocks = Stock::with(['product', 'movements'])->get();
        $conciliados = 0;

        foreach ($stocks as $stock) {
            if (! $stock->needsReconciliation()) {
                continue;
            }

            $diff = $stock->reconciliationDiff();

            if ($diff > 0) {
                $this->movimientoService->registrar(
                    $stock, StockMovement::TYPE_RECONCILIATION_ENTRY,
                    $diff, null, null, 'Conciliación masiva: ajuste positivo de '.$diff.' unidades'
                );
            } else {
                $this->movimientoService->registrar(
                    $stock, StockMovement::TYPE_RECONCILIATION_EXIT,
                    abs($diff), null, null, 'Conciliación masiva: ajuste negativo de '.abs($diff).' unidades'
                );
            }

            $conciliados++;
        }

        return back()->with('success', "Se conciliaron {$conciliados} inventario(s) exitosamente.");
    }
}
