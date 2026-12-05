<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ReporteWebExport implements WithMultipleSheets
{
    public function __construct(
        private readonly array $summaryRows,
        private readonly array $fuelRows,
        private readonly array $orderRows
    ) {}

    public function sheets(): array
    {
        return [
            new ReporteRowsSheetExport('Resumen KPI', $this->summaryRows),
            new ReporteRowsSheetExport('Consumo por Combustible', $this->fuelRows),
            new ReporteRowsSheetExport('Detalle de Órdenes', $this->orderRows),
        ];
    }
}
