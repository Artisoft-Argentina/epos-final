<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class DashboardSellersSheet implements FromArray, WithHeadings, WithTitle
{
    protected $sellers;

    public function __construct($sellers)
    {
        $this->sellers = $sellers;
    }

    public function array(): array
    {
        return collect($this->sellers)->map(function ($seller) {
            return [
                $seller->name,
                $seller->sales_count,
                '$'.number_format($seller->total_amount, 2),
            ];
        })->toArray();
    }

    public function headings(): array
    {
        return ['Vendedor', 'Cantidad Ventas', 'Monto Total'];
    }

    public function title(): string
    {
        return 'Ventas por Vendedor';
    }
}
