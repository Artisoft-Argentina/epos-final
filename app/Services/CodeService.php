<?php

namespace App\Services;

use App\Models\Product;
use Picqer\Barcode\BarcodeGeneratorPNG;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class CodeService
{
    public function generateBarcode($product)
    {
        return $product->ean ?? $product->sku ?? (string) $product->id;
    }

    public function generateQrCode($product)
    {
        return $product->ean ?? $product->sku ?? (string) $product->id;
    }

    public function generateBarcodeImage($code)
    {
        $generator = new BarcodeGeneratorPNG;

        return $generator->getBarcode($code, $generator::TYPE_CODE_128, 2, 50);
    }

    public function generateQrImage($code, $size = 200)
    {
        // Usar SVG en lugar de PNG para evitar dependencia de imagick
        return QrCode::format('svg')
            ->size($size)
            ->errorCorrection('H')
            ->margin(1)
            ->generate($code);
    }

    public function findProductByCode($code)
    {
        return Product::where('ean', $code)
            ->orWhere('barcode', $code)
            ->orWhere('qr_code', $code)
            ->orWhere('sku', $code)
            ->first();
    }

    public function generateFullLabel($product)
    {
        // Generar ambos códigos si no existen
        $barcode = $this->generateBarcode($product);
        $qrCode = $this->generateQrCode($product);

        $qrImage = $this->generateQrImage($qrCode);
        $barcodeImage = $this->generateBarcodeImage($barcode);

        return [
            'product' => $product,
            'barcode' => $barcode,
            'qr_code' => $qrCode,
            'barcode_image' => base64_encode($barcodeImage),
            'qr_image' => base64_encode($qrImage),
        ];
    }
}
