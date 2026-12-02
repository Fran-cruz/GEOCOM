<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SolicitudWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'estado' => ['nullable', 'in:pendiente,aprobada,rechazada'],
            'conductor_id' => ['nullable', 'integer'],
            'tipo_destino' => ['nullable', 'in:vehiculo,mgp,ambos'],
            'actividad' => ['nullable', 'string', 'max:255'],
        ]);
        $solicitudes = $api->get('/solicitudes', [
            ...$filters,
            'per_page' => 15,
            'page' => $request->integer('page', 1),
        ])->json();
        $solicitudIds = array_column(GeocomApiData::records($solicitudes), 'id');
        $orders = $solicitudIds
            ? GeocomApiData::records($api->get('/ordenes', [
                'solicitud_ids' => implode(',', $solicitudIds),
                'per_page' => 100,
            ])->json())
            : [];
        $orderByRequest = [];
        foreach ($orders as $order) {
            if (isset($order['solicitud_id'])) {
                $orderByRequest[$order['solicitud_id']] = $order['id'];
            }
        }

        return Inertia::render('Solicitudes/Index', [
            'solicitudes' => GeocomApiData::paginate($solicitudes, 15),
            'filtros' => $filters,
            'conductores' => GeocomApiData::allRecords($api, '/conductores', ['per_page' => 100]),
            'gasolineras' => GeocomApiData::allRecords($api, '/gasolineras', ['per_page' => 100]),
            'vehiculos' => GeocomApiData::allRecords($api, '/vehiculos', ['per_page' => 100]),
            'ordenesPorSolicitud' => $orderByRequest,
            'ordenCreada' => $request->session()->get('order_created_solicitud_id')
                ? [
                    'id' => $request->session()->get('order_created_id'),
                    'solicitud_id' => $request->session()->get('order_created_solicitud_id'),
                ]
                : null,
        ]);
    }

    public function rechazar(string $id, GeocomApiClient $api)
    {
        $api->post("/solicitudes/{$id}/rechazar");

        return back()->with('success', 'La solicitud fue rechazada en GEOCOM.');
    }
}
