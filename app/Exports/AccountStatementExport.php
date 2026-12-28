<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AccountStatementExport implements FromArray, WithColumnWidths, WithStyles
{
    protected $customer;

    protected $movements;

    protected $summary;

    public function __construct($customer, $movements, $summary)
    {
        $this->customer = $customer;
        $this->movements = $movements;
        $this->summary = $summary;
    }

    public function array(): array
    {
        $data = [];

        // Título
        $data[] = ['ESTADO DE CUENTA'];
        $data[] = [''];

        // Información del cliente
        $data[] = ['Cliente:', $this->customer->business_name];
        // Las personas físicas no tienen CUIT: se documentan con DNI.
        $data[] = ['Documento:', $this->customer->tax_id ?? $this->customer->dni];
        $data[] = ['Email:', $this->customer->email];
        $data[] = ['Teléfono:', $this->customer->phone];
        $data[] = [''];

        // Resumen — las claves vienen en inglés desde CustomerController::accountStatement
        $data[] = ['RESUMEN'];
        $data[] = ['Total Compras:', '$'.number_format($this->summary['total_sales'], 2)];
        $data[] = ['Total Pagado:', '$'.number_format($this->summary['total_paid'], 2)];
        $data[] = ['Saldo Pendiente:', '$'.number_format($this->summary['balance_due'], 2)];
        $data[] = ['Crédito a Favor:', '$'.number_format($this->summary['credit'], 2)];
        $data[] = [''];

        // Libro de movimientos: venta al débito, cobro al crédito, saldo acumulado
        $data[] = ['MOVIMIENTOS'];
        $data[] = ['Fecha', 'Concepto', 'Débito', 'Crédito', 'Saldo'];

        foreach ($this->movements as $movement) {
            $data[] = [
                date('d/m/Y', strtotime($movement['date'])),
                $movement['description'],
                $movement['debit'] ? '$'.number_format($movement['debit'], 2) : '—',
                $movement['credit'] ? '$'.number_format($movement['credit'], 2) : '—',
                '$'.number_format($movement['balance'], 2),
            ];
        }

        return $data;
    }

    public function styles(Worksheet $sheet)
    {
        // Los índices siguen el orden de array(): título, datos del cliente,
        // RESUMEN (4 filas) y el encabezado del historial.
        return [
            1 => ['font' => ['bold' => true, 'size' => 16], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]],
            3 => ['font' => ['bold' => true]],
            8 => ['font' => ['bold' => true, 'size' => 14]],
            14 => ['font' => ['bold' => true, 'size' => 14]],
            15 => ['font' => ['bold' => true], 'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 15,
            'B' => 34,
            'C' => 15,
            'D' => 15,
            'E' => 15,
        ];
    }
}
