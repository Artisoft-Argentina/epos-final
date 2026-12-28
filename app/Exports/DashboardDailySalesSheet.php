<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class DashboardDailySalesSheet implements FromArray, WithHeadings, WithTitle
{
    protected $sales;

    public function __construct($sales)
    {
        $this->sales = $sales;
    }

    public function array(): array
    {
        return collect($this->sales)->map(function ($sale) {
            return [
                $sale->sale_day,
                '$'.number_format($sale->day_total, 2),
            ];
        })->toArray();
    }

    public function headings(): array
    {
        return ['Fecha', 'Total Ventas'];
    }

    public function title(): string
    {
        return 'Ventas Diarias';
    }
}
