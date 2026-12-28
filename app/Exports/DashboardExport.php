<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class DashboardExport implements WithMultipleSheets
{
    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function sheets(): array
    {
        return [
            new DashboardSummarySheet($this->data),
            new DashboardProductsSheet($this->data['topProducts']),
            new DashboardSellersSheet($this->data['salesBySeller']),
            new DashboardDailySalesSheet($this->data['dailySales']),
        ];
    }
}
