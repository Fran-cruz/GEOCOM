<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ReporteApiExport implements WithMultipleSheets
{
    private const TITULOS = [
        'resumen' => 'Resumen general',
        'conductor' => 'Detalle por conductor',
        'gasolinera' => 'Detalle por gasolinera',
    ];

    private const ESTADOS = [
        'completada' => 'Completada',
        'completada_tarde' => 'Completada tarde',
    ];

    public function __construct(
        private readonly string $tipo,
        private readonly array $datos,
        private readonly array $filtros
    ) {}

    public function sheets(): array
    {
        return [
            new ReporteRowsSheetExport('Resumen', $this->summaryRows()),
            new ReporteRowsSheetExport('Por mes', $this->monthRows()),
            new ReporteRowsSheetExport('Por combustible', $this->fuelRows()),
            new ReporteRowsSheetExport('Ranking', $this->rankingRows()),
            new ReporteRowsSheetExport('Ordenes', $this->orderRows()),
        ];
    }

    private function summaryRows(): array
    {
        $desde = $this->filtros['desde'] ?? null;
        $hasta = $this->filtros['hasta'] ?? null;
        $periodo = match (true) {
            (bool) ($desde && $hasta) => Carbon::parse($desde)->format('d/m/Y').' al '.Carbon::parse($hasta)->format('d/m/Y'),
            (bool) $desde => 'Desde el '.Carbon::parse($desde)->format('d/m/Y'),
            (bool) $hasta => 'Hasta el '.Carbon::parse($hasta)->format('d/m/Y'),
            default => 'Todo el historial',
        };
        $aplicados = [];
        if (isset($this->datos['conductor'])) {
            $aplicados[] = 'Conductor: '.$this->datos['conductor']['nombre'];
        }
        if (isset($this->datos['gasolinera'])) {
            $aplicados[] = 'Gasolinera: '.$this->datos['gasolinera']['nombre'];
        }
        if (! empty($this->filtros['conductor_id']) && $this->tipo === 'resumen') {
            $aplicados[] = 'Conductor (id): '.$this->filtros['conductor_id'];
        }
        if (! empty($this->filtros['gasolinera_id']) && $this->tipo !== 'gasolinera') {
            $aplicados[] = 'Gasolinera (id): '.$this->filtros['gasolinera_id'];
        }

        $resumen = $this->datos['resumen'];
        $rows = [
            ['Reporte', self::TITULOS[$this->tipo]],
            ['Periodo', $periodo],
            ['Filtros aplicados', $aplicados ? implode(' | ', $aplicados) : 'Sin filtros'],
            ['Generado', Carbon::now()],
            [],
            ['Indicador', 'Valor'],
        ];
        foreach ([
            ['Monto total (L)', $resumen['monto_total'] ?? null],
            ['Órdenes completadas', $resumen['cantidad_ordenes'] ?? null],
            ['Promedio por orden (L)', $resumen['promedio_orden'] ?? null],
            ['Completadas tarde', $resumen['completadas_tarde'] ?? null],
            ['Órdenes vencidas', $resumen['vencidas'] ?? null],
            ['Cumplimiento (%)', $resumen['cumplimiento_pct'] ?? null],
            ['Galones estimados', $resumen['galones_total'] ?? null],
            ['Km estimados', $resumen['km_total'] ?? null],
            ['Precio promedio por galón (L)', $resumen['precio_promedio_galon'] ?? null],
        ] as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function monthRows(): array
    {
        return [
            ['Mes', 'Monto total (L)'],
            ...array_map(fn ($month) => [$month['mes'], $month['monto_total']], $this->datos['por_mes'] ?? []),
        ];
    }

    private function fuelRows(): array
    {
        return [
            ['Combustible', 'Órdenes', 'Monto total (L)', 'Galones estimados', 'Km estimados'],
            ...array_map(fn ($fuel) => [
                ucfirst((string) $fuel['tipo_combustible']),
                $fuel['cantidad_ordenes'],
                $fuel['monto_total'],
                $fuel['galones_total'],
                $fuel['km_total'],
            ], $this->datos['por_combustible'] ?? []),
        ];
    }

    private function rankingRows(): array
    {
        $sections = match ($this->tipo) {
            'conductor' => [
                'Gasolineras más usadas' => $this->datos['por_gasolinera'] ?? [],
                'Vehículos' => $this->datos['por_vehiculo'] ?? [],
            ],
            'gasolinera' => [
                'Conductores' => $this->datos['por_conductor'] ?? [],
            ],
            default => [
                'Top conductores' => $this->datos['top_conductores'] ?? [],
                'Top gasolineras' => $this->datos['top_gasolineras'] ?? [],
            ],
        };
        $rows = [];
        foreach ($sections as $title => $items) {
            $rows[] = [$title];
            $rows[] = ['Posición', 'Nombre', 'Órdenes', 'Monto total (L)', 'Galones estimados', 'Km estimados'];
            foreach (array_values($items) as $index => $item) {
                $rows[] = [
                    $index + 1,
                    $item['nombre'] ?? trim(($item['placa'] ?? '').' '.($item['descripcion'] ?? '')),
                    $item['cantidad_ordenes'],
                    $item['monto_total'],
                    $item['galones_total'],
                    $item['km_total'],
                ];
            }
        }

        return $rows ?: [['Posición', 'Nombre', 'Órdenes', 'Monto total (L)', 'Galones estimados', 'Km estimados']];
    }

    private function orderRows(): array
    {
        return [
            ['Fecha completada', 'Orden', 'Estado', 'Conductor', 'Gasolinera', 'Vehículo / planta generadora', 'Combustible', 'Galones estimados', 'Monto (L)'],
            ...array_map(fn ($order) => [
                Carbon::parse($order['fecha_completada']),
                $order['numero_orden'],
                self::ESTADOS[$order['estado']] ?? $order['estado'],
                $order['conductor'],
                $order['gasolinera'],
                $order['destino'],
                ucfirst((string) $order['tipo_combustible']),
                $order['galones_estimados'],
                $order['monto'],
            ], $this->datos['ordenes'] ?? []),
        ];
    }
}
