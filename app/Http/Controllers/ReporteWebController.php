<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class ReporteWebController extends Controller
{
    private const STATES = ['pendiente', 'abierta', 'abierta_tarde', 'completada', 'completada_tarde', 'vencida'];

    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $this->filters($request);
        $apiFilters = $this->apiFilters($filters);
        $summary = GeocomApiData::value($api->get('/reportes/resumen', $apiFilters)->json());
        $byDriver = GeocomApiData::records($api->get('/reportes/por-conductor', $apiFilters)->json());
        $byStation = GeocomApiData::records($api->get('/reportes/por-gasolinera', $apiFilters)->json());
        if (! empty($filters['conductor_id'])) {
            $summary['detalle_conductor'] = GeocomApiData::value(
                $api->get("/reportes/conductor/{$filters['conductor_id']}", $apiFilters)->json()
            );
        }
        if (! empty($filters['gasolinera_id'])) {
            $summary['detalle_gasolinera'] = GeocomApiData::value(
                $api->get("/reportes/gasolinera/{$filters['gasolinera_id']}", $apiFilters)->json()
            );
        }
        $orders = $api->get('/ordenes', [...$apiFilters, ...array_filter([
            'estado' => $filters['estado'] ?? null,
            'vehiculo_id' => $filters['vehiculo_id'] ?? null,
            'per_page' => 15,
            'page' => $request->integer('page', 1),
        ])])->json();

        return Inertia::render('Reportes/Index', [
            'filtros' => $filters,
            'resumen' => $summary['resumen'] ?? $summary,
            'porConductor' => $summary['porConductor'] ?? $byDriver,
            'porGasolinera' => $summary['porGasolinera'] ?? $byStation,
            'por_combustible' => $summary['por_combustible'] ?? [],
            'por_mes' => $summary['por_mes'] ?? [],
            'por_vehiculo' => $summary['por_vehiculo'] ?? [],
            'top_conductores' => $summary['top_conductores'] ?? $byDriver,
            'top_gasolineras' => $summary['top_gasolineras'] ?? $byStation,
            'conductores' => GeocomApiData::allRecords($api, '/conductores', ['per_page' => 100]),
            'gasolineras' => GeocomApiData::allRecords($api, '/gasolineras', ['per_page' => 100]),
            'vehiculos' => GeocomApiData::allRecords($api, '/vehiculos', ['per_page' => 100]),
            'ordenes' => GeocomApiData::paginate($orders, 15),
            'export_pdf_url' => route('web.reportes.pdf', $filters),
        ]);
    }

    public function exportarPdf(Request $request, GeocomApiClient $api)
    {
        $filters = $this->filters($request);
        $apiFilters = $this->apiFilters($filters);
        $summaryRaw = $api->get('/reportes/resumen', $apiFilters)->json();
        $summaryPayload = GeocomApiData::value($summaryRaw);
        $summary = $summaryPayload['resumen'] ?? $summaryPayload;
        $summary += [
            'total' => 0,
            'ordenes_ejecutadas' => 0,
            'monto_total' => 0,
            'monto_contabilizado' => 0,
            'promedio_orden' => 0,
            'galones_total' => 0,
            'litros_total' => 0,
            'km_total' => 0,
            'precio_promedio_galon' => 0,
            'cumplimiento_pct' => 0,
            'cumplidas_a_tiempo' => 0,
            'completadas_tarde' => 0,
            'vencidas' => 0,
            'por_estado' => array_fill_keys(self::STATES, 0),
        ];
        $porCombustible = collect($summaryPayload['por_combustible'] ?? [])->map(function ($item) {
            $galones = (float) ($item['galones_total'] ?? 0);

            return [
                'tipo_combustible' => $item['tipo_combustible'] ?? 'N/D',
                'monto_total' => (float) ($item['monto_total'] ?? 0),
                'galones_total' => $galones,
                'litros_total' => isset($item['litros_total'])
                    ? (float) $item['litros_total']
                    : round($galones * 3.78541, 2),
                'precio_promedio_galon' => (float) ($item['precio_promedio_galon'] ?? 0),
            ];
        })->values()->all();
        $filtrosOrdenes = [...$apiFilters, 'per_page' => 100];
        $orders = GeocomApiData::allRecords($api, '/ordenes', $filtrosOrdenes);
        $pdfOrders = $this->normalizePdfOrders($orders);

        return Pdf::loadView('pdf.reporte-ordenes', [
            'resumen' => $summary,
            'por_combustible' => $porCombustible,
            'ordenes' => $pdfOrders,
            'generadoEn' => now()->format('d/m/Y H:i'),
            'usuario' => $request->user(),
            'filtrosAplicados' => array_filter([
                'Desde' => $filters['desde'] ?? null,
                'Hasta' => $filters['hasta'] ?? null,
                'Estado' => $filters['estado'] ?? null,
            ]),
            'etiquetasEstados' => array_combine(self::STATES, [
                'Pendiente', 'Abierta', 'Abierta tarde', 'Completada', 'Completada tarde', 'Vencida',
            ]),
        ])->setPaper('a4', 'landscape')->download('reporte-ordenes-'.now()->format('Ymd-His').'.pdf');
    }

    public function exportarExcel(Request $request, GeocomApiClient $api)
    {
        $filters = $this->filters($request);
        $apiFilters = $this->apiFilters($filters);
        $summaryRaw = $api->get('/reportes/resumen', $apiFilters)->json();
        $summaryPayload = GeocomApiData::value($summaryRaw);
        $summary = $summaryPayload['resumen'] ?? $summaryPayload;
        $summary += [
            'total' => 0,
            'ordenes_ejecutadas' => 0,
            'monto_total' => 0,
            'monto_contabilizado' => 0,
            'promedio_orden' => 0,
            'galones_total' => 0,
            'litros_total' => 0,
            'km_total' => 0,
            'precio_promedio_galon' => 0,
            'cumplimiento_pct' => 0,
            'cumplidas_a_tiempo' => 0,
            'completadas_tarde' => 0,
            'vencidas' => 0,
            'por_estado' => array_fill_keys(self::STATES, 0),
        ];
        $porCombustible = collect($summaryPayload['por_combustible'] ?? [])->map(function ($item) {
            $galones = (float) ($item['galones_total'] ?? 0);

            return [
                'tipo_combustible' => $item['tipo_combustible'] ?? 'N/D',
                'monto_total' => (float) ($item['monto_total'] ?? 0),
                'galones_total' => $galones,
                'litros_total' => isset($item['litros_total'])
                    ? (float) $item['litros_total']
                    : round($galones * 3.78541, 2),
                'precio_promedio_galon' => (float) ($item['precio_promedio_galon'] ?? 0),
            ];
        })->values()->all();
        $orders = GeocomApiData::allRecords($api, '/ordenes', [...$apiFilters, 'per_page' => 100]);
        $orders = $this->normalizePdfOrders($orders);

        $summaryMetrics = [
            ['Órdenes filtradas', $summary['total']],
            ['Órdenes ejecutadas', $summary['ordenes_ejecutadas']],
            ['Monto autorizado ejecutado', $summary['monto_total']],
            ['Monto real conciliado', $summary['monto_contabilizado']],
        ];
        $operationalMetrics = [
            ['Promedio por orden', $summary['promedio_orden'], 'Galones estimados', $summary['galones_total'], 'Litros estimados', $summary['litros_total']],
            ['Km estimados', $summary['km_total'], 'Precio promedio/galón', $summary['precio_promedio_galon'], 'Cumplimiento a tiempo', $summary['cumplimiento_pct']],
            ['Cumplidas a tiempo', $summary['cumplidas_a_tiempo'], 'Completadas tarde', $summary['completadas_tarde'], 'Vencidas', $summary['vencidas']],
        ];
        $stateLabels = array_combine(self::STATES, [
            'Pendiente', 'Abierta', 'Abierta tarde', 'Completada', 'Completada tarde', 'Vencida',
        ]);
        $stateRows = [['Estado', 'Cantidad']];
        foreach ($summary['por_estado'] as $state => $count) {
            $stateRows[] = [$stateLabels[$state] ?? $state, $count];
        }
        $appliedFilters = array_filter([
            'Desde' => $filters['desde'] ?? null,
            'Hasta' => $filters['hasta'] ?? null,
            'Estado' => isset($filters['estado']) ? ($stateLabels[$filters['estado']] ?? $filters['estado']) : null,
            'Vehículo ID' => $filters['vehiculo_id'] ?? null,
            'Conductor ID' => $filters['conductor_id'] ?? null,
            'Gasolinera ID' => $filters['gasolinera_id'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
        $reportMetadata = 'Generado: '.now()->format('d/m/Y H:i').' | Exportado por: '.$request->user()->name.' ('.$request->user()->email.')';
        $filterMetadata = $appliedFilters === []
            ? 'Sin filtros; se muestran todas las órdenes.'
            : implode(' | ', array_map(
                fn ($label, $value) => $label.': '.$value,
                array_keys($appliedFilters),
                array_values($appliedFilters)
            ));
        $summaryRows = [
            ['GEOCOM'],
            ['Gestión de operaciones y combustible'],
            ['Reporte de órdenes y consumos'],
            ['Generado / Exportado por', $reportMetadata],
            ['Filtros aplicados'],
            ['Filtro', 'Valor'],
        ];
        foreach ($appliedFilters ?: ['Filtros' => 'Sin filtros; se muestran todas las órdenes.'] as $label => $value) {
            $summaryRows[] = [$label, $value];
        }
        $summaryRows[] = [];
        $summaryRows[] = ['Resumen ejecutivo'];
        $summaryRows[] = ['Indicador', 'Valor'];
        foreach ($summaryMetrics as $metric) {
            $summaryRows[] = $metric;
        }
        $summaryRows[] = ['Indicadores operativos'];
        foreach ($operationalMetrics as $metric) {
            $summaryRows[] = $metric;
        }
        $summaryRows[] = ['Órdenes por estado'];
        $summaryRows = [...$summaryRows, ...$stateRows];

        $fuelRows = [[
            'Combustible',
            'Monto total',
            'Galones',
            'Litros',
            'Precio promedio por galón',
        ]];
        foreach ($porCombustible as $fuel) {
            $fuelRows[] = [
                $fuel['tipo_combustible'],
                $fuel['monto_total'],
                $fuel['galones_total'],
                $fuel['litros_total'],
                $fuel['precio_promedio_galon'],
            ];
        }

        $orderRows = [[
            'Orden',
            'Asignación',
            'Conductor',
            'Gasolinera',
            'Estado',
            'Destino',
            'Combustible',
            'Precio/galón',
            'Galones',
            'Km estimados',
            'Monto asignado',
            'Monto real conciliado',
        ]];
        foreach ($orders as $order) {
            $details = data_get($order, 'detalles', []);
            foreach ($details ?: [null] as $detail) {
                $date = data_get($order, 'fecha_asignacion');
                $conciliation = data_get($detail, 'conciliacion');
                $hasDetail = $detail !== null;
                $orderRows[] = [
                    data_get($order, 'numero_orden') ?? data_get($order, 'id', ''),
                    $date instanceof \DateTimeInterface ? $date->format('d/m/Y H:i') : ($date ?? '—'),
                    data_get($order, 'conductor.usuario.name') ?? '—',
                    data_get($order, 'gasolinera.nombre') ?? '—',
                    $stateLabels[data_get($order, 'estado')] ?? data_get($order, 'estado', '—'),
                    $hasDetail
                        ? (data_get($detail, 'vehiculo.placa') ?? data_get($detail, 'descripcion_mgp') ?? 'MGP')
                        : 'Sin detalles registrados',
                    $hasDetail ? (data_get($detail, 'tipo_combustible') ?? '—') : '',
                    $hasDetail ? (data_get($detail, 'precio_galon') ?? '—') : '',
                    $hasDetail ? (data_get($detail, 'galones_estimados') ?? '—') : '',
                    $hasDetail ? (data_get($detail, 'km_estimados') ?? '—') : '',
                    $hasDetail ? (float) data_get($detail, 'monto', 0) : '',
                    data_get($conciliation, 'estado') === 'cerrada'
                        ? (float) data_get($conciliation, 'monto_real', 0)
                        : '—',
                ];
            }
        }

        $tables = [
            ['Resumen KPI', $summaryRows],
            ['Consumo por Combustible', $fuelRows],
            ['Detalle de Órdenes', $orderRows],
        ];
        $filename = 'reporte-ordenes-'.now()->format('Y-m-d');

        if (class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $text = '#172033';
            $muted = '#5B6575';
            $styleSection = static function ($sheet, string $range): void {
                $sheet->getStyle($range)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '176B55'], 'size' => 11],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F6F4']],
                    'borders' => ['bottom' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
                ]);
            };
            $styleTable = static function ($sheet, string $headerRange, int $firstRow, int $lastRow, int $lastColumn): void {
                $sheet->getStyle($headerRange)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '176B55']],
                    'alignment' => ['vertical' => 'center', 'wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
                ]);
                if ($lastRow >= $firstRow) {
                    $bodyRange = 'A'.$firstRow.':'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColumn).$lastRow;
                    $sheet->getStyle($bodyRange)->applyFromArray([
                        'font' => ['color' => ['rgb' => '172033'], 'size' => 9],
                        'alignment' => ['vertical' => 'center', 'wrapText' => true],
                        'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
                    ]);
                    for ($row = $firstRow; $row <= $lastRow; $row++) {
                        if (($row - $firstRow) % 2 === 1) {
                            $sheet->getStyle('A'.$row.':'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColumn).$row)
                                ->getFill()->setFillType('solid')->getStartColor()->setRGB('F7F9FB');
                        }
                    }
                }
            };
            $styleTitle = static function ($sheet, string $range, string $cell, string $value, int $size = 12): void {
                $sheet->mergeCells($range);
                $sheet->setCellValue($cell, $value);
                $sheet->getStyle($range)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => $size],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '176B55']],
                    'alignment' => ['vertical' => 'center'],
                ]);
            };
            $styleTableHeader = static function ($sheet, string $range): void {
                $sheet->getStyle($range)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '5B6575'], 'size' => 9],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F3F5F8']],
                    'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
                    'alignment' => ['vertical' => 'center', 'wrapText' => true],
                ]);
            };
            $formatTableBody = static function ($sheet, string $range): void {
                $sheet->getStyle($range)->applyFromArray([
                    'font' => ['color' => ['rgb' => '172033'], 'size' => 9],
                    'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
                    'alignment' => ['vertical' => 'center', 'wrapText' => true],
                ]);
            };

            $summarySheet = $spreadsheet->getActiveSheet();
            $summarySheet->setTitle('Resumen KPI');
            $summarySheet->setShowGridlines(false);
            $summarySheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9)->getColor()->setRGB($text);
            $styleTitle($summarySheet, 'A1:H1', 'A1', 'GEOCOM', 18);
            $summarySheet->mergeCells('A2:H2');
            $summarySheet->setCellValue('A2', 'Gestión de operaciones y combustible');
            $summarySheet->getStyle('A2:H2')->getFont()->getColor()->setRGB($muted);
            $summarySheet->mergeCells('A3:H3');
            $summarySheet->setCellValue('A3', 'Reporte de órdenes y consumos');
            $summarySheet->getStyle('A3:H3')->getFont()->setBold(true)->setSize(14);
            $summarySheet->mergeCells('A4:H4');
            $summarySheet->setCellValue('A4', $reportMetadata);
            $summarySheet->getStyle('A4:H4')->getFont()->getColor()->setRGB($muted);

            $styleSection($summarySheet, 'A6:H6');
            $summarySheet->mergeCells('A6:H6');
            $summarySheet->setCellValue('A6', 'Filtros aplicados');
            $summarySheet->setCellValue('A7', 'Filtro');
            $summarySheet->setCellValue('B7', 'Valor');
            $styleTableHeader($summarySheet, 'A7:B7');
            $filterRow = 8;
            if ($appliedFilters === []) {
                $summarySheet->fromArray([['Filtros', 'Sin filtros; se muestran todas las órdenes.']], null, 'A'.$filterRow);
                $filterRow++;
            } else {
                foreach ($appliedFilters as $label => $value) {
                    $summarySheet->fromArray([[$label, $value]], null, 'A'.$filterRow++);
                }
            }
            $formatTableBody($summarySheet, 'A8:B'.($filterRow - 1));

            $kpiSectionRow = $filterRow + 1;
            $styleSection($summarySheet, 'A'.$kpiSectionRow.':H'.$kpiSectionRow);
            $summarySheet->mergeCells('A'.$kpiSectionRow.':H'.$kpiSectionRow);
            $summarySheet->setCellValue('A'.$kpiSectionRow, 'Resumen ejecutivo');
            $cardLabelsRow = $kpiSectionRow + 1;
            $cardValuesRow = $cardLabelsRow + 1;
            $cardRanges = [['A', 'B'], ['C', 'D'], ['E', 'F'], ['G', 'H']];
            foreach ($summaryMetrics as $index => [$label, $value]) {
                [$firstColumn, $lastColumn] = $cardRanges[$index];
                $labelRange = $firstColumn.$cardLabelsRow.':'.$lastColumn.$cardLabelsRow;
                $valueRange = $firstColumn.$cardValuesRow.':'.$lastColumn.$cardValuesRow;
                $summarySheet->mergeCells($labelRange);
                $summarySheet->mergeCells($valueRange);
                $summarySheet->setCellValue($firstColumn.$cardLabelsRow, mb_strtoupper($label, 'UTF-8'));
                $summarySheet->setCellValue($firstColumn.$cardValuesRow, $value);
                $summarySheet->getStyle($labelRange)->applyFromArray([
                    'font' => ['color' => ['rgb' => '5B6575'], 'size' => 8],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F6F4']],
                    'alignment' => ['wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D9E7E2']]],
                ]);
                $summarySheet->getStyle($valueRange)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '176B55'], 'size' => 15],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F6F4']],
                    'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D9E7E2']]],
                    'alignment' => ['vertical' => 'center'],
                ]);
                if (in_array($index, [2, 3], true)) {
                    $summarySheet->getStyle($valueRange)->getNumberFormat()->setFormatCode('"L" #,##0.00');
                }
            }
            $metricsTitleRow = $cardValuesRow + 2;
            $styleSection($summarySheet, 'A'.$metricsTitleRow.':F'.$metricsTitleRow);
            $summarySheet->mergeCells('A'.$metricsTitleRow.':F'.$metricsTitleRow);
            $summarySheet->setCellValue('A'.$metricsTitleRow, 'Indicadores operativos');
            $metricRow = $metricsTitleRow + 1;
            foreach ($operationalMetrics as $metric) {
                $summarySheet->fromArray([$metric], null, 'A'.$metricRow);
                foreach (['A', 'C', 'E'] as $column) {
                    $styleTableHeader($summarySheet, $column.$metricRow);
                }
                foreach (['B', 'D', 'F'] as $column) {
                    $formatTableBody($summarySheet, $column.$metricRow);
                }
                $metricRow++;
            }
            $summarySheet->getStyle('B'.($metricsTitleRow + 1))->getNumberFormat()->setFormatCode('"L" #,##0.00');
            $summarySheet->getStyle('B'.($metricsTitleRow + 2))->getNumberFormat()->setFormatCode('#,##0.00');
            $summarySheet->getStyle('D'.($metricsTitleRow + 1))->getNumberFormat()->setFormatCode('#,##0.00');
            $summarySheet->getStyle('D'.($metricsTitleRow + 2))->getNumberFormat()->setFormatCode('"L" #,##0.00');
            $summarySheet->getStyle('D'.($metricsTitleRow + 3))->getNumberFormat()->setFormatCode('#,##0');
            $summarySheet->getStyle('F'.($metricsTitleRow + 1))->getNumberFormat()->setFormatCode('#,##0.00');
            $summarySheet->getStyle('F'.($metricsTitleRow + 2))->getNumberFormat()->setFormatCode('0.0"%"');
            $summarySheet->getStyle('B'.($metricsTitleRow + 3))->getNumberFormat()->setFormatCode('#,##0');
            $summarySheet->getStyle('F'.($metricsTitleRow + 3))->getNumberFormat()->setFormatCode('#,##0');
            $fuelTitleRow = $metricRow + 1;
            $statusTitleRow = $fuelTitleRow;
            $styleSection($summarySheet, 'A'.$fuelTitleRow.':E'.$fuelTitleRow);
            $summarySheet->mergeCells('A'.$fuelTitleRow.':E'.$fuelTitleRow);
            $summarySheet->setCellValue('A'.$fuelTitleRow, 'Consumo estimado por combustible');
            $styleSection($summarySheet, 'G'.$statusTitleRow.':H'.$statusTitleRow);
            $summarySheet->mergeCells('G'.$statusTitleRow.':H'.$statusTitleRow);
            $summarySheet->setCellValue('G'.$statusTitleRow, 'Órdenes por estado');
            $fuelHeaderRow = $fuelTitleRow + 1;
            $summarySheet->fromArray($fuelRows, null, 'A'.$fuelHeaderRow);
            $fuelLastRow = $fuelHeaderRow + count($fuelRows) - 1;
            $styleTable($summarySheet, 'A'.$fuelHeaderRow.':E'.$fuelHeaderRow, $fuelHeaderRow + 1, $fuelLastRow, 5);
            if ($fuelLastRow > $fuelHeaderRow) {
                $summarySheet->getStyle('B'.($fuelHeaderRow + 1).':B'.$fuelLastRow)->getNumberFormat()->setFormatCode('"L" #,##0.00');
                $summarySheet->getStyle('C'.($fuelHeaderRow + 1).':D'.$fuelLastRow)->getNumberFormat()->setFormatCode('#,##0.00');
                $summarySheet->getStyle('E'.($fuelHeaderRow + 1).':E'.$fuelLastRow)->getNumberFormat()->setFormatCode('"L" #,##0.00');
            }
            $stateHeaderRow = $statusTitleRow + 1;
            $summarySheet->fromArray($stateRows, null, 'G'.$stateHeaderRow);
            $stateLastRow = $stateHeaderRow + count($stateRows) - 1;
            $summarySheet->getStyle('G'.$stateHeaderRow.':H'.$stateHeaderRow)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '5B6575'], 'size' => 9],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F3F5F8']],
                'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
            ]);
            if ($stateLastRow > $stateHeaderRow) {
                $summarySheet->getStyle('G'.($stateHeaderRow + 1).':H'.$stateLastRow)->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D6DCE5']]],
                    'font' => ['size' => 9, 'color' => ['rgb' => '172033']],
                ]);
            }
            foreach (range('A', 'H') as $column) {
                $summarySheet->getColumnDimension($column)->setAutoSize(true);
            }
            $summarySheet->getColumnDimension('A')->setWidth(27);
            $summarySheet->getColumnDimension('B')->setWidth(18);
            $summarySheet->getColumnDimension('C')->setWidth(22);
            $summarySheet->getColumnDimension('D')->setWidth(16);
            $summarySheet->getColumnDimension('E')->setWidth(22);
            $summarySheet->getColumnDimension('F')->setWidth(17);
            $summarySheet->getColumnDimension('G')->setWidth(20);
            $summarySheet->getColumnDimension('H')->setWidth(17);
            $summarySheet->getRowDimension(1)->setRowHeight(30);
            $summarySheet->getRowDimension($cardValuesRow)->setRowHeight(27);
            $summarySheet->freezePane('A7');
            $summarySheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
            $summarySheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
            $summarySheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.3)->setRight(0.3);
            $summarySheet->getSheetProperties()->setPageSetUpPrFitToPage(true);

            $fuelSheet = $spreadsheet->createSheet();
            $fuelSheet->setTitle('Consumo por Combustible');
            $fuelSheet->setShowGridlines(false);
            $styleTitle($fuelSheet, 'A1:E1', 'A1', 'GEOCOM · Reporte de órdenes y consumos');
            $fuelSheet->mergeCells('A2:E2');
            $fuelSheet->setCellValue('A2', 'Consumo estimado por combustible');
            $fuelSheet->getStyle('A2:E2')->getFont()->setBold(true)->setSize(13);
            $fuelSheet->mergeCells('A3:E3');
            $fuelSheet->setCellValue('A3', $reportMetadata);
            $fuelSheet->getStyle('A3:E3')->getFont()->getColor()->setRGB($muted);
            $fuelSheet->mergeCells('A4:E4');
            $fuelSheet->setCellValue('A4', $filterMetadata);
            $fuelSheet->getStyle('A4:E4')->applyFromArray([
                'font' => ['color' => ['rgb' => '5B6575'], 'italic' => true, 'size' => 8],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F6F4']],
            ]);
            $fuelSheet->fromArray($fuelRows, null, 'A5');
            $fuelLast = 4 + count($fuelRows);
            $styleTable($fuelSheet, 'A5:E5', 6, $fuelLast, 5);
            if ($fuelLast >= 6) {
                $fuelSheet->getStyle('B6:B'.$fuelLast)->getNumberFormat()->setFormatCode('"L" #,##0.00');
                $fuelSheet->getStyle('C6:D'.$fuelLast)->getNumberFormat()->setFormatCode('#,##0.00');
                $fuelSheet->getStyle('E6:E'.$fuelLast)->getNumberFormat()->setFormatCode('"L" #,##0.00');
            }
            foreach (['A' => 28, 'B' => 20, 'C' => 16, 'D' => 16, 'E' => 28] as $column => $width) {
                $fuelSheet->getColumnDimension($column)->setWidth($width);
            }
            $fuelSheet->freezePane('A6');
            $fuelSheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
            $fuelSheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
            $fuelSheet->getSheetProperties()->setPageSetUpPrFitToPage(true);

            $ordersSheet = $spreadsheet->createSheet();
            $ordersSheet->setTitle('Detalle de Órdenes');
            $ordersSheet->setShowGridlines(false);
            $styleTitle($ordersSheet, 'A1:L1', 'A1', 'GEOCOM · Reporte de órdenes y consumos');
            $ordersSheet->mergeCells('A2:L2');
            $ordersSheet->setCellValue('A2', 'Detalle de órdenes y consumos');
            $ordersSheet->getStyle('A2:L2')->getFont()->setBold(true)->setSize(13);
            $ordersSheet->mergeCells('A3:L3');
            $ordersSheet->setCellValue('A3', $reportMetadata);
            $ordersSheet->getStyle('A3:L3')->getFont()->getColor()->setRGB($muted);
            $ordersSheet->mergeCells('A4:L4');
            $ordersSheet->setCellValue('A4', $filterMetadata);
            $ordersSheet->getStyle('A4:L4')->applyFromArray([
                'font' => ['color' => ['rgb' => '5B6575'], 'italic' => true, 'size' => 8],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F6F4']],
            ]);
            $ordersSheet->fromArray($orderRows, null, 'A5');
            $ordersLast = 4 + count($orderRows);
            $styleTable($ordersSheet, 'A5:L5', 6, $ordersLast, 12);
            if ($ordersLast >= 6) {
                $ordersSheet->getStyle('H6:H'.$ordersLast)->getNumberFormat()->setFormatCode('"L" #,##0.00');
                $ordersSheet->getStyle('I6:J'.$ordersLast)->getNumberFormat()->setFormatCode('#,##0.00');
                $ordersSheet->getStyle('K6:L'.$ordersLast)->getNumberFormat()->setFormatCode('"L" #,##0.00');
            }
            foreach ([
                'A' => 16, 'B' => 18, 'C' => 23, 'D' => 23, 'E' => 18, 'F' => 20,
                'G' => 16, 'H' => 15, 'I' => 13, 'J' => 15, 'K' => 18, 'L' => 22,
            ] as $column => $width) {
                $ordersSheet->getColumnDimension($column)->setWidth($width);
            }
            $ordersSheet->getStyle('H6:L'.$ordersLast)->getAlignment()->setHorizontal(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT
            );
            $ordersSheet->freezePane('A6');
            $ordersSheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
            $ordersSheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
            $ordersSheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.25)->setRight(0.25);
            $ordersSheet->getSheetProperties()->setPageSetUpPrFitToPage(true);

            return response()->streamDownload(
                static fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output'),
                $filename.'.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            );
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ($tables as [$title, $rows]) {
            fputcsv($stream, [$title]);
            foreach ($rows as $row) {
                fputcsv($stream, $row);
            }
            fputcsv($stream, []);
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return response($content, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.xls"',
        ]);
    }

    private function normalizePdfOrders(array $orders): array
    {
        $orders = array_map(function ($order) {
            $order = $this->pdfRecordArray($order);
            $fechaAsignacion = $order['fecha_asignacion'] ?? null;
            $conductor = $this->normalizePdfRelation($order['conductor'] ?? null, []);
            if ($conductor !== null) {
                $conductor['usuario'] = $this->normalizePdfRelation(
                    $conductor['usuario'] ?? null,
                    ['name' => null]
                );
            }

            $details = $order['detalles'] ?? [];
            $details = is_array($details) ? array_values(array_map(function ($detail) {
                $detail = $this->pdfRecordArray($detail);
                $conciliation = $this->normalizePdfRelation(
                    $detail['conciliacion'] ?? null,
                    ['estado' => null, 'monto_real' => null]
                );

                return [
                    ...$detail,
                    'precio_galon' => $detail['precio_galon'] ?? null,
                    'galones_estimados' => $detail['galones_estimados'] ?? null,
                    'km_estimados' => $detail['km_estimados'] ?? null,
                    'monto' => $detail['monto'] ?? 0,
                    'tipo_combustible' => $detail['tipo_combustible'] ?? null,
                    'descripcion_mgp' => $detail['descripcion_mgp'] ?? null,
                    'vehiculo' => $this->normalizePdfRelation(
                        $detail['vehiculo'] ?? null,
                        ['placa' => null, 'marca' => null, 'modelo' => null]
                    ),
                    'conciliacion' => $conciliation,
                ];
            }, $details)) : [];

            return [
                ...$order,
                'numero_orden' => $order['numero_orden'] ?? null,
                'fecha_asignacion' => $fechaAsignacion === null || $fechaAsignacion === ''
                    ? null
                    : Carbon::parse($fechaAsignacion),
                'estado' => $order['estado'] ?? null,
                'monto_total' => $order['monto_total'] ?? $order['monto_autorizado'] ?? null,
                'monto_autorizado' => $order['monto_autorizado'] ?? $order['monto_total'] ?? null,
                'conductor' => $conductor,
                'gasolinera' => $this->normalizePdfRelation(
                    $order['gasolinera'] ?? null,
                    ['nombre' => null]
                ),
                'vehiculo' => $this->normalizePdfRelation(
                    $order['vehiculo'] ?? null,
                    ['placa' => null, 'marca' => null, 'modelo' => null]
                ),
                'detalles' => $details,
            ];
        }, $orders);

        return GeocomApiData::objects($orders);
    }

    private function normalizePdfRelation($relation, array $defaults): ?array
    {
        if ($relation === null) {
            return null;
        }

        return array_replace($defaults, $this->pdfRecordArray($relation));
    }

    private function pdfRecordArray($record): array
    {
        if (is_array($record)) {
            return $record;
        }

        return is_object($record) ? get_object_vars($record) : [];
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'estado' => ['nullable', 'in:'.implode(',', self::STATES)],
            'vehiculo_id' => ['nullable', 'integer'],
            'conductor_id' => ['nullable', 'integer'],
            'gasolinera_id' => ['nullable', 'integer'],
        ]);
    }

    private function apiFilters(array $filters): array
    {
        return array_filter($filters, fn ($key) => in_array(
            $key,
            ['desde', 'hasta', 'estado', 'vehiculo_id', 'conductor_id', 'gasolinera_id'],
            true
        ), ARRAY_FILTER_USE_KEY);
    }
}
