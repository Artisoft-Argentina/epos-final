<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class DashboardSummarySheet implements FromArray, WithHeadings, WithTitle
{
    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function array(): array
    {
        return [
            ['Total Ventas Acumulado', '$'.number_format($this->data['totalSales'], 2)],
            ['Clientes Nuevos', $this->data['newCustomers']],
            ['Ventas del Mes', '$'.number_format($this->data['monthSales'], 2)],
            ['Saldo Impagas', '$'.number_format($this->data['unpaidBalance'], 2)],
        ];
    }

    public function headings(): array
    {
        return ['Métrica', 'Valor'];
    }

    public function title(): string
    {
        return 'Resumen';
    }
}
