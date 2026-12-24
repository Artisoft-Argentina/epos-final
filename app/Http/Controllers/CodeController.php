<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CodeController extends Controller
{
    public function __construct(protected CodeService $codeService) {}

    public function generateCodes(Product $product)
    {
        $data = $this->codeService->generateFullLabel($product);

        $pdf = Pdf::loadView('pdf.product-label', [
            'product' => $product,
            'barcode' => $data['barcode'],
            'qr_code' => $data['qr_code'],
            'barcode_image' => $data['barcode_image'],
            'qr_image' => $data['qr_image'],
        ])->setPaper([0, 0, 226.77, 396.85]); // ~80x140mm vertical

        return $pdf->stream("etiqueta-{$product->sku}.pdf");
    }

    public function generateBarcode(Product $product)
    {
        $code = $this->codeService->generateBarcode($product);
        $image = $this->codeService->generateBarcodeImage($code);

        return response($image)->header('Content-Type', 'image/png');
    }

    public function generateQrCode(Product $product)
    {
        $code = $this->codeService->generateQrCode($product);
        $image = $this->codeService->generateQrImage($code);

        return response($image)->header('Content-Type', 'image/svg+xml');
    }

    public function searchByCode(Request $request)
    {
        $code = $request->input('code');

        if (! $code) {
            return response()->json(['error' => 'Código requerido'], 400);
        }

        try {
            $product = $this->codeService->findProductByCode($code);

            if (! $product) {
                return response()->json(['error' => 'Artículo no encontrado'], 404);
            }

            return response()->json([
                'product' => $product->load(['category', 'brand', 'stock', 'priceLists', 'images']),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error interno del servidor'], 500);
        }
    }

    public function printLabels(Request $request)
    {
        $validated = $request->validate([
            'products' => 'required|array|min:1',
            'products.*' => 'required|string|exists:products,id',
        ], [
            'products.required' => 'Elegí al menos un artículo para imprimir.',
            'products.min' => 'Elegí al menos un artículo para imprimir.',
        ]);

        $products = Product::query()->whereIn('id', $validated['products'])->get();

        $labels = $products->map(fn ($product) => $this->codeService->generateFullLabel($product))->values();

        $pdf = Pdf::loadView('pdf.product-labels', [
            'labels' => $labels,
        ])->setPaper('a4');

        return $pdf->stream('etiquetas.pdf');
    }

    public function scanner()
    {
        return Inertia::render('Codes/Scanner');
    }
}
