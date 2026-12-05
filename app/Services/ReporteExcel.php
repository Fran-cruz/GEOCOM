<?php

namespace App\Services;

use App\Exports\ReporteApiExport;

class ReporteExcel
{
    public function generar(string $tipo, array $datos, array $filtros): ReporteApiExport
    {
        return new ReporteApiExport($tipo, $datos, $filtros);
    }
}
