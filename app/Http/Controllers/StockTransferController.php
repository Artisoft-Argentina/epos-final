<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\ActivityRecorder;
use App\Services\StockTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;

class StockTransferController extends Controller
{
    public function __construct(private StockTransferService $service) {}

    public function index(Request $request)
    {
        $query = StockTransfer::with(['originWarehouse', 'destinationWarehouse', 'requestedBy'])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('warehouse_id')) {
            $query->where(function ($q) use ($request) {
                $q->where('origin_warehouse_id', $request->warehouse_id)
                    ->orWhere('destination_warehouse_id', $request->warehouse_id);
            });
        }

        return Inertia::render('Inventario/Transferencias/Index', [
            'transfers' => $query->paginate(15),
            'warehouses' => Warehouse::active()->orderBy('name')->get(),
            'filters' => $request->only(['status', 'warehouse_id']),
        ]);
    }

    public function create()
    {
        $warehouses = Warehouse::active()->orderBy('name')->get();

        $stocks = Stock::with('product:id,sku,name')
            ->where('quantity', '>', 0)
            ->get()
            ->map(fn ($s) => [
                'product_id' => $s->product_id,
                'product_name' => $s->product->name,
                'product_sku' => $s->product->sku,
                'warehouse_id' => $s->warehouse_id,
                'available' => (int) $s->quantity,
            ])
            ->values();

        return Inertia::render('Inventario/Transferencias/Create', [
            'warehouses' => $warehouses,
            'stocks' => $stocks,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'origin_warehouse_id' => 'required|exists:warehouses,id',
            'destination_warehouse_id' => 'required|exists:warehouses,id|different:origin_warehouse_id',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $transfer = $this->service->request(
            $data['origin_warehouse_id'],
            $data['destination_warehouse_id'],
            $data['items'],
            auth()->id(),
            $data['notes'] ?? null
        );

        $this->recordActivity('created', $transfer);

        return redirect()->route('transferencias.show', $transfer->id)
            ->with('success', 'Transferencia creada exitosamente.');
    }

    public function show(StockTransfer $transferencia)
    {
        $transferencia->load([
            'originWarehouse',
            'destinationWarehouse',
            'requestedBy',
            'receivedBy',
            'items.product',
        ]);

        return Inertia::render('Inventario/Transferencias/Show', [
            'transfer' => $transferencia,
        ]);
    }

    public function dispatchTransfer(StockTransfer $transferencia)
    {
        abort_unless(auth()->user()->isAdmin(), 403, 'Solo un administrador puede despachar transferencias.');

        return $this->attempt(function () use ($transferencia) {
            $this->service->dispatch($transferencia);
            $this->recordActivity('dispatched', $transferencia);
        }, 'Transferencia despachada exitosamente.');
    }

    public function receive(Request $request, StockTransfer $transferencia)
    {
        abort_unless(auth()->user()->isAdmin(), 403, 'Solo un administrador puede recibir transferencias.');

        $receivedQuantities = null;

        if ($request->has('received_quantities')) {
            $request->validate([
                'received_quantities' => 'array',
                'received_quantities.*' => 'integer|min:0',
            ]);
            $receivedQuantities = $request->input('received_quantities');
        }

        try {
            $received = $this->service->receive($transferencia, $receivedQuantities)->load('items');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $missing = $received->missingUnits();
        $this->recordActivity('received', $transferencia, $missing > 0 ? ['missing' => $missing] : []);

        return back()->with('success', $missing > 0
            ? "Transferencia recibida con diferencias: faltan {$missing} unidades de las despachadas, que se registraron como merma."
            : 'Transferencia recibida exitosamente.');
    }

    public function cancel(StockTransfer $transferencia)
    {
        abort_unless(auth()->user()->isAdmin(), 403, 'Solo un administrador puede cancelar transferencias.');

        return $this->attempt(function () use ($transferencia) {
            $this->service->cancel($transferencia);
            $this->recordActivity('cancelled', $transferencia);
        }, 'Transferencia cancelada.');
    }

    public function destroy(StockTransfer $transferencia)
    {
        abort_unless(auth()->user()->isAdmin(), 403, 'Solo un administrador puede eliminar transferencias.');

        if (! in_array($transferencia->status, ['draft', 'cancelled'], true)) {
            return back()->with('error', 'Solo se puede eliminar una transferencia en borrador o cancelada.');
        }

        $transferencia->delete();
        $this->recordActivity('deleted', $transferencia);

        return redirect()->route('transferencias.index')->with('success', 'Transferencia eliminada.');
    }

    /** Un paso que no corresponde al estado o sin stock se avisa, no se rompe. */
    private function attempt(callable $step, string $success): RedirectResponse
    {
        try {
            $step();
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function recordActivity(string $action, StockTransfer $transfer, array $extra = []): void
    {
        ActivityRecorder::record('transferencias', $action, $transfer, ['label' => (string) $transfer->transfer_number] + $extra);
    }
}
