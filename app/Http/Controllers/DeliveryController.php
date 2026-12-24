<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\ActivityRecorder;
use App\Services\DeliveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DeliveryController extends Controller
{
    public function __construct(private DeliveryService $deliveryService) {}

    public function index(Request $request)
    {
        $query = Delivery::with(['sale.customer', 'product', 'warehouse'])
            ->orderBy('delivery_date', 'asc');

        if ($request->user()->isVendedor()) {
            $query->whereHas('sale', fn ($sale) => $sale->visibleTo($request->user()));
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        } else {
            $query->where('status', Delivery::STATUS_PENDING);
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($saleId = $request->input('sale_id')) {
            $query->where('sale_id', $saleId);
        }

        return Inertia::render('Deliveries/Index', [
            'deliveries' => $query->paginate(20),
            'warehouses' => Warehouse::active()->orderBy('is_default', 'desc')->orderBy('name')->get(['id', 'name', 'is_default']),
            'selected_status' => $status ?? Delivery::STATUS_PENDING,
            'selected_warehouse_id' => $warehouseId,
            'selected_sale_id' => $saleId ?: null,
        ]);
    }

    public function create(Sale $sale)
    {
        $this->ensureSaleVisible($sale);

        return Inertia::render('Deliveries/Create', [
            'sale' => $sale->load(['customer', 'products', 'deliveries.warehouse']),
            'warehouses' => Warehouse::active()->orderBy('is_default', 'desc')->orderBy('name')->get(['id', 'name', 'is_default']),
        ]);
    }

    public function store(Request $request, Sale $sale)
    {
        $this->ensureSaleVisible($sale);

        $request->validate([
            'deliveries' => 'required|array|min:1',
            'deliveries.*.product_id' => 'required|exists:products,id',
            'deliveries.*.quantity' => 'required|integer|min:1',
            'deliveries.*.warehouse_id' => 'required|exists:warehouses,id',
            'delivery_date' => 'required|date',
            'notes' => 'nullable|string',
        ]);

        if ($sale->isCancelled()) {
            return back()->with('error', 'No se pueden registrar entregas de una venta cancelada.');
        }

        try {
            DB::transaction(function () use ($request, $sale) {
                // Lock sobre la venta: serializa doble submit / concurrencia.
                $lockedSale = Sale::lockForUpdate()->findOrFail($sale->id);

                if ($lockedSale->isCancelled()) {
                    throw new \RuntimeException('No se pueden registrar entregas de una venta cancelada.');
                }

                foreach ($request->deliveries as $deliveryData) {
                    $productId = $deliveryData['product_id'];
                    $quantity = (int) $deliveryData['quantity'];

                    $pendingToDeliver = $this->deliveryService->remainingToDeliver($lockedSale, $productId);

                    if ($quantity > $pendingToDeliver) {
                        throw new \RuntimeException("No se puede entregar más de lo pendiente (pendiente: {$pendingToDeliver}).");
                    }

                    $this->deliveryService->create(
                        $lockedSale,
                        $productId,
                        $quantity,
                        $deliveryData['warehouse_id'],
                        Delivery::STATUS_DELIVERED,
                        \Carbon\Carbon::parse($request->delivery_date),
                        $request->notes,
                        auth()->id(),
                    );

                    $this->deliveryService->settlePending($lockedSale, $productId, $deliveryData['warehouse_id']);
                }
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        ActivityRecorder::record('entregas', 'created', $sale, [
            'label' => $this->saleNumber($sale),
            'items' => count($request->deliveries),
        ]);

        return redirect()->route('sales.index')->with('success', 'Entrega registrada y stock descontado exitosamente');
    }

    public function markDelivered(Request $request, Delivery $delivery)
    {
        $this->ensureSaleVisible($delivery->sale);

        $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'quantity' => 'nullable|integer|min:1',
        ]);

        if ($delivery->sale && $delivery->sale->isCancelled()) {
            return back()->with('error', 'No se pueden entregar ítems de una venta cancelada.');
        }

        if ($delivery->isDelivered()) {
            return back()->with('error', 'Esta entrega ya fue completada');
        }

        try {
            $this->deliveryService->markDelivered(
                $delivery,
                $request->warehouse_id,
                auth()->id(),
                $request->filled('quantity') ? $request->integer('quantity') : null,
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->recordActivity('delivered', $delivery);

        return back()->with('success', 'Entrega marcada como completada');
    }

    public function cancel(Delivery $delivery)
    {
        $this->ensureSaleVisible($delivery->sale);

        if ($delivery->isDelivered()) {
            return back()->with('error', 'No se puede cancelar una entrega ya completada. Use revertir desde la venta.');
        }

        $delivery->update(['status' => Delivery::STATUS_CANCELLED]);
        $this->recordActivity('cancelled', $delivery);

        return back()->with('success', 'Entrega cancelada');
    }

    public function updateWarehouse(Request $request, Delivery $delivery)
    {
        $this->ensureSaleVisible($delivery->sale);

        if ($delivery->isDelivered()) {
            return back()->with('error', 'No se puede cambiar el almacén de una entrega ya completada.');
        }

        $request->validate(['warehouse_id' => 'required|exists:warehouses,id']);
        $delivery->update(['warehouse_id' => $request->warehouse_id]);

        return back()->with('success', 'Almacén de entrega actualizado.');
    }

    public function destroy(Delivery $delivery)
    {
        $this->ensureSaleVisible($delivery->sale);

        $this->deliveryService->delete($delivery);
        $this->recordActivity('deleted', $delivery);

        return back()->with('success', 'Entrega eliminada exitosamente');
    }

    private function saleNumber(?Sale $sale): string
    {
        return $sale ? $sale->pos_number.'-'.$sale->invoice_number : '';
    }

    private function recordActivity(string $action, Delivery $delivery): void
    {
        ActivityRecorder::record('entregas', $action, $delivery, [
            'label' => $this->saleNumber($delivery->sale),
            'sale' => $this->saleNumber($delivery->sale),
            'quantity' => $delivery->quantity,
        ]);
    }
}
