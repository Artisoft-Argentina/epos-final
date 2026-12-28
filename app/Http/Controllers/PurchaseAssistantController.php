<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\PdfProcessorService;
use App\Services\StockMovementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class PurchaseAssistantController extends Controller
{
    private PdfProcessorService $pdfProcessor;

    public function __construct(
        PdfProcessorService $pdfProcessor,
        private StockMovementService $stockMovementService
    ) {
        $this->pdfProcessor = $pdfProcessor;
    }

    public function index()
    {
        return Inertia::render('PurchaseAssistant/Index');
    }

    public function processPdf(Request $request)
    {
        // Log para debugging
        Log::info('Request recibido', [
            'has_file' => $request->hasFile('file'),
            'files' => array_keys($request->allFiles()),
            'file_valid' => $request->hasFile('file') && $request->file('file')->isValid(),
        ]);

        try {
            $request->validate([
                'file' => 'required|file|max:10240|mimes:pdf,jpeg,jpg,png,gif,bmp,tiff',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validación fallida', ['errors' => $e->errors()]);

            return response()->json([
                'success' => false,
                'error' => 'Error de validación',
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }

        $file = $request->file('file');
        $fullPath = $file->getRealPath();

        try {
            $result = $this->pdfProcessor->extractAndProcess($fullPath);

            if (isset($result['error'])) {
                return response()->json([
                    'success' => false,
                    'error' => $result['error'],
                ], 400);
            }

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            Log::error('Error procesando archivo', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Error al procesar el archivo: '.$e->getMessage(),
            ], 500);
        }
    }

    public function addToInventory(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'supplier_id' => 'nullable|exists:suppliers,id',
        ], [
            'items.required' => 'No hay artículos con cantidad para agregar.',
            'items.*.product_id.*' => 'El artículo :attribute no existe.',
            'items.*.quantity.*' => 'La cantidad de :attribute tiene que ser un número entero mayor a 0.',
        ], collect($request->input('items'))->flatMap(function ($item, $i) {
            $name = '«'.(data_get($item, 'description') ?: 'ítem '.((int) $i + 1)).'»';

            return ["items.{$i}.product_id" => $name, "items.{$i}.quantity" => $name];
        })->all());

        $warehouse = Warehouse::getDefault();
        if (! $warehouse) {
            return response()->json([
                'success' => false,
                'added' => [],
                'errors' => ['No hay un almacén por defecto configurado.'],
            ], 422);
        }

        $added = [];
        $errors = [];

        foreach ($request->input('items') as $item) {
            try {
                $product = Product::findOrFail($item['product_id']);

                // record() ya actualiza la cantidad del stock.
                DB::transaction(fn () => $this->stockMovementService->record(
                    Stock::forProductInWarehouse($product->id, $warehouse->id),
                    StockMovement::TYPE_ASSISTANT_ENTRY,
                    (int) $item['quantity'],
                    null,
                    null,
                    'Ingreso por asistente IA'
                ));

                $added[] = [
                    'product' => $product->name,
                    'quantity' => (int) $item['quantity'],
                ];
            } catch (\Exception $e) {
                $errors[] = "Error: {$e->getMessage()}";
            }
        }

        return response()->json([
            'success' => true,
            'added' => $added,
            'errors' => $errors,
        ]);
    }
}
