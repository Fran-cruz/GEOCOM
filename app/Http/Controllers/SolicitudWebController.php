<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SolicitudWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'estado' => ['nullable', 'in:pendiente,aprobada,rechazada'],
            'conductor_id' => ['nullable', 'integer'],
            'tipo_destino' => ['nullable', 'in:vehiculo,mgp,ambos'],
            'destino' => ['nullable', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'buscar' => ['nullable', 'string', 'max:255'],
            'actividad' => ['nullable', 'string', 'max:255'],
        ]);
        $solicitudes = GeocomApiData::allRecords($api, '/solicitudes', ['per_page' => 100]);
        $solicitudes = array_values(array_filter($solicitudes, function ($solicitud) use ($filters) {
            if (isset($filters['estado'])
                && Str::lower((string) ($solicitud['estado'] ?? '')) !== $filters['estado']) {
                return false;
            }

            if (isset($filters['conductor_id'])
                && (string) ($solicitud['conductor_id'] ?? $solicitud['conductor']['id'] ?? '') !== (string) $filters['conductor_id']) {
                return false;
            }

            if (isset($filters['tipo_destino'])
                && ($solicitud['tipo_destino'] ?? '') !== $filters['tipo_destino']) {
                return false;
            }

            $destinationValues = [
                $solicitud['tipo_destino'] ?? null,
                $solicitud['destino'] ?? null,
                $solicitud['descripcion_mgp'] ?? null,
                $solicitud['vehiculo']['placa'] ?? null,
                $solicitud['vehiculo']['nombre'] ?? null,
                $solicitud['vehiculo']['marca'] ?? null,
                $solicitud['vehiculo']['modelo'] ?? null,
            ];
            $destination = GeocomApiData::normalizeSearch(implode(' ', array_filter($destinationValues, 'is_scalar')));

            if (isset($filters['destino'])
                && ! str_contains($destination, GeocomApiData::normalizeSearch($filters['destino']))) {
                return false;
            }

            $searchable = [
                $solicitud['descripcion_actividad'] ?? null,
                $solicitud['descripcion'] ?? null,
                '#'.($solicitud['id'] ?? ''),
                ...$destinationValues,
            ];
            $haystack = GeocomApiData::normalizeSearch(implode(' ', array_filter($searchable, 'is_scalar')));
            foreach (['descripcion', 'buscar', 'actividad'] as $field) {
                if (isset($filters[$field])
                    && ! str_contains($haystack, GeocomApiData::normalizeSearch($filters[$field]))) {
                    return false;
                }
            }

            return true;
        }));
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
            'solicitudes' => GeocomApiData::paginateCollection(
                $solicitudes,
                10,
                $request->integer('page', 1),
                $request->url(),
                $request->except('page')
            ),
            'filtros' => $filters,
            'conductores' => GeocomApiData::allRecords($api, '/conductores', ['per_page' => 100]),
            'gasolineras' => GeocomApiData::allRecords($api, '/gasolineras', ['per_page' => 100]),
            'vehiculos' => GeocomApiData::allRecords($api, '/vehiculos', ['per_page' => 100]),
            'ordenesPorSolicitud' => $orderByRequest,
            'ordenCreada' => $request->session()->get('order_created_solicitud_id')
                ? [
                    'id' => $request->session()->get('order_created_id'),
                    'numero_orden' => $request->session()->get('order_created_numero'),
                    'solicitud_id' => $request->session()->get('order_created_solicitud_id'),
                ]
                : null,
        ]);
    }

    public function rechazar(string $id, GeocomApiClient $api)
    {
        $api->post("/solicitudes/{$id}/rechazar");

        return back()->with('success', 'La solicitud fue rechazada en GESTCOM.');
    }
}
