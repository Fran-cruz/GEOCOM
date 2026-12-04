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

        $summaryRows = [['Indicador', 'Valor']];
        foreach ($summary as $key => $value) {
            if ($key === 'por_estado' && is_array($value)) {
                foreach ($value as $state => $count) {
                    $summaryRows[] = ['Órdenes '.str_replace('_', ' ', ucfirst($state)), $count];
                }
            } elseif (is_scalar($value) || $value === null) {
                $summaryRows[] = [ucfirst(str_replace('_', ' ', $key)), $value ?? ''];
            }
        }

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
            'Fecha de asignación',
            'Estado',
            'Conductor',
            'Gasolinera',
            'Vehículo',
            'Combustible',
            'Galones estimados',
            'Kilómetros estimados',
            'Monto autorizado',
            'Estado de conciliación',
            'Monto real',
        ]];
        foreach ($orders as $order) {
            $details = data_get($order, 'detalles', []);
            foreach ($details ?: [null] as $detail) {
                $date = data_get($order, 'fecha_asignacion');
                $orderRows[] = [
                    data_get($order, 'numero_orden') ?? data_get($order, 'id', ''),
                    $date instanceof \DateTimeInterface ? $date->format('Y-m-d H:i:s') : ($date ?? ''),
                    data_get($order, 'estado', ''),
                    data_get($order, 'conductor.usuario.name', ''),
                    data_get($order, 'gasolinera.nombre', ''),
                    data_get($detail, 'vehiculo.placa') ?: data_get($order, 'vehiculo.placa', ''),
                    data_get($detail, 'tipo_combustible', ''),
                    data_get($detail, 'galones_estimados', ''),
                    data_get($detail, 'km_estimados', ''),
                    data_get($detail, 'monto', ''),
                    data_get($detail, 'conciliacion.estado', ''),
                    data_get($detail, 'conciliacion.monto_real', ''),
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
            foreach ($tables as $index => [$title, $rows]) {
                $sheet = $index === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
                $sheet->setTitle($title);
                $sheet->fromArray($rows, null, 'A1');
                $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
                for ($column = 1; $column <= count($rows[0]); $column++) {
                    $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column);
                    $sheet->getColumnDimension($letter)->setAutoSize(true);
                }
            }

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
