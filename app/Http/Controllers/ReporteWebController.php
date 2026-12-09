<?php

namespace App\Http\Controllers;

use App\Exports\ReporteWebExport;
use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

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
            // Mantener la ruta relativa para que el navegador use el host actual
            // y no una APP_URL antigua como localhost.
            'export_pdf_url' => '/reportes/exportar-pdf',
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
        $ordersByState = collect($orders)->pluck('estado')->filter()->countBy();
        $orders = $this->normalizePdfOrders($orders);

        $summaryMetrics = [
            ['Órdenes filtradas', $summary['total'] ?? count($orders)],
            ['Órdenes ejecutadas', $summary['ordenes_ejecutadas'] ?? $summary['cantidad_ordenes']
                ?? ($ordersByState->get('completada', 0) + $ordersByState->get('completada_tarde', 0))],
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
        foreach ($stateLabels as $state => $label) {
            $stateRows[] = [$label, $ordersByState->get($state, 0)];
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
        $summaryRows = [
            ['GESTCOM'],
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

        $filename = 'reporte-ordenes-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new ReporteWebExport($summaryRows, $fuelRows, $orderRows), $filename);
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
