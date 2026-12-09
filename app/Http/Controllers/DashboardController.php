<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Inertia\Inertia;

class DashboardController extends Controller
{
    private const ESTADOS_ORDEN = [
        'pendiente', 'abierta', 'abierta_tarde', 'completada',
        'completada_tarde', 'vencida', 'cancelada',
    ];

    public function index(GeocomApiClient $api)
    {
        $fuel = GeocomApiData::records($api->get('/combustibles')->json());
        $ordersPayload = $api->get('/ordenes', ['per_page' => 100])->json();
        $orders = GeocomApiData::records($ordersPayload);
        $pendingPayload = $api->get('/solicitudes', ['estado' => 'pendiente', 'per_page' => 5])->json();
        $latestOrdersPayload = $api->get('/ordenes', ['per_page' => 5])->json();
        $reports = $api->get('/reportes/resumen')->json();
        $summary = GeocomApiData::value($reports);

        $ordersByState = array_fill_keys(self::ESTADOS_ORDEN, 0);
        foreach ($orders as $order) {
            $state = $order['estado'] ?? null;
            if (isset($ordersByState[$state])) {
                $ordersByState[$state]++;
            }
        }

        $pendingRequests = GeocomApiData::records($pendingPayload);
        $latestOrders = GeocomApiData::records($latestOrdersPayload);
        $histories = [];
        foreach (['san_pedro_sula', 'tegucigalpa'] as $city) {
            $histories[$city] = $api->get('/combustibles/historial', [
                'ciudad' => $city,
                'semanas' => 12,
            ])->json();
        }

        return Inertia::render('Dashboard/Index', [
            'solicitudesPendientes' => (int) ($pendingPayload['total'] ?? count($pendingRequests)),
            'ordenesPorEstado' => $summary['por_estado'] ?? $ordersByState,
            'ordenesEjecutadas' => (int) ($summary['ordenes_ejecutadas'] ?? count(array_filter(
                $orders,
                fn ($order) => in_array($order['estado'] ?? '', ['completada', 'completada_tarde'], true)
            ))),
            'gastoEjecutado' => (float) ($summary['monto_consumido'] ?? $summary['monto_total'] ?? 0),
            'gastoCompletado' => (float) ($summary['monto_consumido'] ?? $summary['monto_total'] ?? 0),
            'preciosVigentes' => array_values(array_filter(
                $fuel,
                fn ($price) => in_array($price['combustible'] ?? '', ['super', 'regular', 'diesel'], true)
            )),
            'historialPrecios' => $histories,
            'ultimasSolicitudes' => array_slice($pendingRequests, 0, 5),
            'ultimasOrdenes' => array_slice($latestOrders, 0, 5),
        ]);
    }
}
