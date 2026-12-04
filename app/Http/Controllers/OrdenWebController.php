<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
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
        $orders = GeocomApiData::allRecords($api, '/ordenes', ['per_page' => 100]);
        $orders = array_values(array_filter(array_map(function ($order) {
            $state = Str::lower((string) ($order['estado'] ?? ''));
            $expiry = $order['fecha_vencimiento'] ?? $order['expira_en'] ?? null;
            $expiry ??= $state === 'abierta'
                ? ($order['vence_apertura'] ?? null)
                : ($order['vence_asignacion'] ?? null);

            if (in_array($state, ['pendiente', 'abierta'], true)
                && $expiry
                && Carbon::parse($expiry)->isPast()) {
                $order['estado'] = 'vencida';
            }

            return $order;
        }, $orders)));
        $from = isset($filters['desde']) ? Carbon::parse($filters['desde'])->toDateString() : null;
        $through = isset($filters['hasta']) ? Carbon::parse($filters['hasta'])->toDateString() : null;
        $orders = array_values(array_filter($orders, function ($order) use ($filters, $from, $through) {
            if (isset($filters['estado'])
                && Str::lower((string) ($order['estado'] ?? '')) !== $filters['estado']) {
                return false;
            }

            if (isset($filters['conductor_id'])
                && (string) ($order['conductor_id'] ?? $order['conductor']['id'] ?? '') !== (string) $filters['conductor_id']) {
                return false;
            }

            if (isset($filters['gasolinera_id'])
                && (string) ($order['gasolinera_id'] ?? $order['gasolinera']['id'] ?? '') !== (string) $filters['gasolinera_id']) {
                return false;
            }

            if (isset($filters['vehiculo_id'])) {
                $details = $order['detalles'] ?? [];
                if (! is_array($details) || $details === []) {
                    $details = $order['lineas'] ?? [];
                }
                $hasVehicle = collect($details)->contains(fn ($detail) =>
                    (string) ($detail['vehiculo_id'] ?? $detail['vehiculo']['id'] ?? '') === (string) $filters['vehiculo_id']
                );
                if (! $hasVehicle) {
                    return false;
                }
            }

            $date = $order['fecha_asignacion'] ?? $order['fecha_emision'] ?? $order['created_at'] ?? null;
            if ($from !== null && (! $date || Carbon::parse($date)->toDateString() < $from)) {
                return false;
            }
            if ($through !== null && (! $date || Carbon::parse($date)->toDateString() > $through)) {
                return false;
            }

            if (isset($filters['buscar'])) {
                $details = $order['detalles'] ?? [];
                if (! is_array($details) || $details === []) {
                    $details = $order['lineas'] ?? [];
                }
                $solicitudId = $order['solicitud_id'] ?? $order['solicitud']['id'] ?? null;
                $values = [
                    $order['codigo_orden'] ?? null,
                    $order['numero_orden'] ?? null,
                    '#'.($order['id'] ?? ''),
                    $solicitudId,
                    $solicitudId === null ? null : "Solicitud #{$solicitudId}",
                    $order['solicitud']['codigo'] ?? null,
                    $order['conductor']['usuario']['name'] ?? null,
                    $order['conductor']['usuario']['email'] ?? null,
                    $order['conductor']['name'] ?? null,
                    $order['conductor']['nombre'] ?? null,
                    $order['gasolinera']['nombre'] ?? null,
                ];
                foreach (is_array($details) ? $details : [] as $detail) {
                    $values[] = $detail['vehiculo']['placa'] ?? null;
                    $values[] = $detail['vehiculo']['marca'] ?? null;
                    $values[] = $detail['vehiculo']['modelo'] ?? null;
                    $values[] = $detail['descripcion_mgp'] ?? null;
                }

                $haystack = GeocomApiData::normalizeSearch(implode(' ', array_filter($values, 'is_scalar')));
                $needle = GeocomApiData::normalizeSearch($filters['buscar']);
                $wordHaystack = trim(preg_replace('/[^a-z0-9]+/', ' ', $haystack) ?? '');
                $wordNeedle = trim(preg_replace('/[^a-z0-9]+/', ' ', $needle) ?? '');
                $compactHaystack = preg_replace('/[^a-z0-9]+/', '', $haystack) ?? '';
                $compactNeedle = preg_replace('/[^a-z0-9]+/', '', $needle) ?? '';

                if (! str_contains($wordHaystack, $wordNeedle)
                    && ! str_contains($compactHaystack, $compactNeedle)) {
                    return false;
                }
            }

            return true;
        }));
        $fuelPrices = [];
        foreach (GeocomApiData::records($api->get('/combustibles')->json()) as $price) {
            $fuel = $this->normalizeFuel($price['combustible'] ?? null);
            if (! $fuel) {
                continue;
            }

            $price['combustible'] = $fuel;
            $price['ciudad'] = $this->normalizeCity($price['ciudad'] ?? null) ?? ($price['ciudad'] ?? '');
            $fuelPrices[] = $price;
        }
        $requests = GeocomApiData::allRecords($api, '/solicitudes', [
            'estado' => 'pendiente',
            'per_page' => 100,
        ]);

        return Inertia::render('Ordenes/Index', [
            'ordenes' => GeocomApiData::paginateCollection(
                $orders,
                10,
                $request->integer('page', 1),
                $request->url(),
                $request->except('page')
            ),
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
        $request->merge([
            'ciudad' => $this->normalizeCity($request->input('ciudad')) ?? $request->input('ciudad'),
        ]);
        $data = $request->validate([
            'solicitud_id' => ['required', 'integer'],
            'gasolinera_id' => ['nullable', 'integer'],
            'ciudad' => ['required', 'in:tegucigalpa,san_pedro_sula'],
            'return_to' => ['nullable', 'in:solicitudes'],
            'horas_vigencia' => ['required', 'integer', 'between:1,3'],
            'detalles' => ['required', 'array', 'min:1', 'max:2'],
            'detalles.*.tipo_destino' => ['required', 'in:vehiculo,mgp'],
            'detalles.*.vehiculo_id' => ['nullable', 'required_if:detalles.*.tipo_destino,vehiculo', 'integer'],
            'detalles.*.descripcion_mgp' => ['nullable', 'required_if:detalles.*.tipo_destino,mgp', 'string', 'max:150'],
            'detalles.*.monto' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
        ]);
        $returnTo = $data['return_to'] ?? null;
        unset($data['return_to']);
        $response = $api->post('/ordenes', $data);

        if ($returnTo === 'solicitudes') {
            $order = GeocomApiData::value($response->json());
            $orderId = $order['id'] ?? $order['orden']['id'] ?? null;
            $redirect = redirect('/solicitudes')
                ->with('success', 'La solicitud fue aprobada y la orden se creó en GEOCOM.')
                ->with('order_created_solicitud_id', $data['solicitud_id']);

            if ($orderId) {
                $redirect->with('order_created_id', $orderId);
            }

            return $redirect;
        }

        return back()->with('success', 'La orden fue creada en GEOCOM y quedó vinculada a la solicitud.');
    }

    public function estimar(Request $request, GeocomApiClient $api)
    {
        $request->merge([
            'ciudad' => $this->normalizeCity($request->input('ciudad')) ?? $request->input('ciudad'),
            'combustible' => $this->normalizeFuel($request->input('combustible')) ?? $request->input('combustible'),
            'tipo_combustible' => $this->normalizeVehicleFuel($request->input('tipo_combustible')) ?? $request->input('tipo_combustible'),
        ]);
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
        $order = GeocomApiData::unwrap($api->get("/ordenes/{$id}")->json());
        $orders = GeocomApiData::list($api->get('/ordenes', ['per_page' => 100])->json());
        $listedOrder = collect($orders)->first(
            fn ($candidate) => (string) ($candidate['id'] ?? '') === (string) $id
        );

        if (is_array($listedOrder)) {
            $order = array_replace($listedOrder, $order);

            foreach (['conductor', 'gasolinera', 'solicitud', 'fecha_emision', 'fecha_vencimiento'] as $field) {
                if (in_array($order[$field] ?? null, [null, '', []], true) && ! in_array($listedOrder[$field] ?? null, [null, '', []], true)) {
                    $order[$field] = $listedOrder[$field];
                } elseif (is_array($order[$field] ?? null) && is_array($listedOrder[$field] ?? null)) {
                    $order[$field] = array_replace_recursive($listedOrder[$field], $order[$field]);
                }
            }

            $orderDetails = $order['detalles'] ?? [];
            if (! is_array($orderDetails) || $orderDetails === []) {
                $orderDetails = $order['lineas'] ?? [];
            }
            $listedDetails = $listedOrder['detalles'] ?? [];
            if (! is_array($listedDetails) || $listedDetails === []) {
                $listedDetails = $listedOrder['lineas'] ?? [];
            }
            if (! is_array($orderDetails) || $orderDetails === []) {
                $orderDetails = $listedDetails;
            } elseif (is_array($listedDetails) && $listedDetails !== []) {
                $orderDetails = array_replace_recursive($listedDetails, $orderDetails);
            }
            if (is_array($orderDetails) && $orderDetails !== []) {
                $order['detalles'] = $orderDetails;
            }
        }

        if (! is_array($order['detalles'] ?? null) || $order['detalles'] === []) {
            $order['detalles'] = is_array($order['lineas'] ?? null) ? $order['lineas'] : [];
        }
        if (empty($order['monto_total']) || (float) $order['monto_total'] === 0.0) {
            $order['monto_total'] = round(array_sum(array_map(
                fn ($detail) => (float) ($detail['monto'] ?? $detail['monto_autorizado'] ?? $detail['monto_autorizado_total'] ?? 0),
                $order['detalles']
            )), 2);
        }

        $expiry = null;
        foreach (['fecha_vencimiento', 'vence_asignacion', 'expira_en'] as $field) {
            if (! empty($order[$field])) {
                $expiry = $order[$field];
                break;
            }
        }
        if (in_array(Str::lower((string) ($order['estado'] ?? '')), ['pendiente', 'abierta'], true)
            && $expiry
            && Carbon::parse($expiry)->isPast()) {
            $order['estado'] = 'vencida';
        }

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

    private function normalizeCity($value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $city = Str::ascii(mb_strtolower(trim($value), 'UTF-8'));
        $city = preg_replace('/[\s_-]+/', ' ', $city);

        if ($city === 'sps' || str_contains($city, 'san pedro sula')) {
            return 'san_pedro_sula';
        }

        if (str_contains($city, 'tegucigalpa') || str_contains($city, 'distrito central')) {
            return 'tegucigalpa';
        }

        return null;
    }

    private function normalizeFuel($value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $fuel = preg_replace('/[\s_-]+/', '', Str::ascii(mb_strtolower(trim($value), 'UTF-8')));
        if (str_contains($fuel, 'diesel')) {
            return 'diesel';
        }
        if (str_contains($fuel, 'super')) {
            return 'super';
        }
        if (in_array($fuel, ['regular', 'gasolina', 'gasoline'], true)) {
            return 'regular';
        }

        return null;
    }

    private function normalizeVehicleFuel($value): ?string
    {
        $fuel = $this->normalizeFuel($value);

        return match ($fuel) {
            'diesel' => 'diesel',
            'regular', 'super' => 'gasolina',
            default => null,
        };
    }
}
