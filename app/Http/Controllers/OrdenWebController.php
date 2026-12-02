<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OrdenWebController extends Controller
{
    private const ESTADOS = [
        'pendiente', 'abierta', 'abierta_tarde', 'completada',
        'completada_tarde', 'vencida', 'cancelada',
    ];

    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'estado' => ['nullable', 'in:'.implode(',', self::ESTADOS)],
            'conductor_id' => ['nullable', 'integer'],
            'gasolinera_id' => ['nullable', 'integer'],
            'vehiculo_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);
        $fuelPrices = array_values(array_filter(
            GeocomApiData::records($api->get('/combustibles')->json()),
            fn ($price) => in_array($price['combustible'] ?? '', ['regular', 'super', 'diesel'], true)
        ));
        $orders = $api->get('/ordenes', [
            ...$filters,
            'per_page' => 15,
            'page' => $request->integer('page', 1),
        ])->json();
        $requests = GeocomApiData::allRecords($api, '/solicitudes', [
            'estado' => 'pendiente',
            'per_page' => 100,
        ]);

        return Inertia::render('Ordenes/Index', [
            'ordenes' => GeocomApiData::paginate($orders, 15),
            'filtros' => $filters,
            'conductores' => GeocomApiData::allRecords($api, '/conductores', ['per_page' => 100]),
            'gasolineras' => GeocomApiData::allRecords($api, '/gasolineras', ['per_page' => 100]),
            'vehiculos' => GeocomApiData::allRecords($api, '/vehiculos', ['per_page' => 100]),
            'solicitudesPendientes' => $requests,
            'preciosVigentes' => $fuelPrices,
        ]);
    }

    public function store(Request $request, GeocomApiClient $api)
    {
        $data = $request->validate([
            'solicitud_id' => ['required', 'integer'],
            'gasolinera_id' => ['nullable', 'integer'],
            'ciudad' => ['required', 'in:tegucigalpa,san_pedro_sula'],
            'horas_vigencia' => ['required', 'integer', 'between:1,3'],
            'detalles' => ['required', 'array', 'min:1', 'max:2'],
            'detalles.*.tipo_destino' => ['required', 'in:vehiculo,mgp'],
            'detalles.*.vehiculo_id' => ['nullable', 'required_if:detalles.*.tipo_destino,vehiculo', 'integer'],
            'detalles.*.descripcion_mgp' => ['nullable', 'required_if:detalles.*.tipo_destino,mgp', 'string', 'max:150'],
            'detalles.*.monto' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
        ]);
        $api->post('/ordenes', $data);

        return back()->with('success', 'La orden fue creada en GEOCOM y quedó vinculada a la solicitud.');
    }

    public function estimar(Request $request, GeocomApiClient $api)
    {
        $data = $request->validate([
            'monto' => ['required', 'numeric', 'min:0.01'],
            'vehiculo_id' => ['nullable', 'integer', 'required_without:tipo_combustible'],
            'tipo_combustible' => ['nullable', 'in:diesel,gasolina'],
            'ciudad' => ['nullable', 'in:tegucigalpa,san_pedro_sula'],
            'combustible' => ['nullable', 'in:regular,super,diesel'],
        ]);

        return response()->json($api->post('/ordenes/estimar', $data)->json());
    }

    public function rehabilitar(Request $request, string $id, GeocomApiClient $api)
    {
        $data = $request->validate([
            'horas_vigencia' => ['required', 'integer', 'between:1,3'],
            'password' => ['required', 'string'],
        ]);
        $api->post("/ordenes/{$id}/rehabilitar", $data);

        return back()->with('success', 'La orden fue rehabilitada en GEOCOM.');
    }

    public function show(string $id, GeocomApiClient $api)
    {
        $order = GeocomApiData::value($api->get("/ordenes/{$id}")->json());

        return Inertia::render('Ordenes/Show', ['orden' => $this->normalizeEvidenceUrls($order)]);
    }

    public function verEvidencia(string $id, GeocomApiClient $api)
    {
        $response = $api->get("/evidencias/{$id}");

        return response($response->body(), $response->status(), [
            'Content-Type' => $response->header('Content-Type', 'application/octet-stream'),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function normalizeEvidenceUrls(array $order): array
    {
        foreach ($order['detalles'] ?? [] as $detailIndex => $detail) {
            foreach ($detail['evidencias'] ?? [] as $evidenceIndex => $evidence) {
                if (isset($evidence['id'])) {
                    $order['detalles'][$detailIndex]['evidencias'][$evidenceIndex]['url']
                        = route('web.evidencias.ver', ['id' => $evidence['id']]);
                }
            }
        }

        return $order;
    }
}
