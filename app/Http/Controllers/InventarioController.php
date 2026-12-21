<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\MovimientoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use RuntimeException;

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
        try {
            $diff = $this->reconcileStock($inventario, 'Conciliación');
        } catch (RuntimeException) {
            return back()->with('error', "No se pudo conciliar '{$inventario->product->name}': los movimientos suman un stock negativo. Revisá sus movimientos.");
        }

        if ($diff === 0) {
            return back()->with('info', 'El inventario ya está conciliado.');
        }

        return back()->with('success', "Inventario de '{$inventario->product->name}' conciliado exitosamente.");
    }

    public function reconcileAll()
    {
        $reconciled = 0;
        $failed = 0;

        foreach (Stock::with('product')->get() as $stock) {
            try {
                if ($this->reconcileStock($stock, 'Conciliación masiva') !== 0) {
                    $reconciled++;
                }
            } catch (RuntimeException) {
                $failed++;
            }
        }

        $message = "Se conciliaron {$reconciled} inventario(s) exitosamente.";

        if ($failed > 0) {
            return back()->with('error', "{$message} {$failed} no se pudo conciliar porque sus movimientos suman un stock negativo.");
        }

        return back()->with('success', $message);
    }

    /**
     * Iguala la cantidad materializada con el stock calculado por los movimientos,
     * con una fila bloqueada para que dos conciliaciones no se pisen.
     *
     * @return int la diferencia que se corrigió (0 si ya coincidía)
     *
     * @throws RuntimeException si la corrección dejaría el stock en negativo
     */
    private function reconcileStock(Stock $stock, string $label): int
    {
        return DB::transaction(function () use ($stock, $label): int {
            $locked = Stock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $diff = $locked->reconciliationDiff();

            if ($diff === 0) {
                return 0;
            }

            $this->movimientoService->registrar(
                $locked,
                $diff > 0 ? StockMovement::TYPE_RECONCILIATION_ENTRY : StockMovement::TYPE_RECONCILIATION_EXIT,
                abs($diff),
                null,
                null,
                $label.': ajuste '.($diff > 0 ? 'positivo' : 'negativo').' de '.abs($diff).' unidades'
            );

            return $diff;
        });
    }
}
