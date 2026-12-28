<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class DashboardProductsSheet implements FromArray, WithHeadings, WithTitle
{
    protected $products;

    public function __construct($products)
    {
        $this->products = $products;
    }

    public function array(): array
    {
        return collect($this->products)->map(function ($product) {
            return [
                $product->name,
                $product->total_sold,
            ];
        })->toArray();
    }

    public function headings(): array
    {
        return ['Producto', 'Cantidad Vendida'];
    }

    public function title(): string
    {
        return 'Productos Más Vendidos';
    }
}
