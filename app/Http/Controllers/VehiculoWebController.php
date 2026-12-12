<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Inertia\Inertia;

class VehiculoWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'placa' => ['nullable', 'string', 'max:100'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo_combustible' => ['nullable', 'in:super,regular,diesel,gasolina'],
            'activo' => ['nullable', 'in:1,0,true,false'],
        ]);
        $perPage = 15;
        $currentPage = max(1, $request->integer('page', 1));
        $filters['activo'] = match (Str::lower((string) ($filters['activo'] ?? ''))) {
            '1', 'true' => '1',
            '0', 'false' => '0',
            default => '',
        };
        $vehicles = GeocomApiData::allRecords($api, '/vehiculos', ['per_page' => 100]);
        if (in_array($filters['activo'], ['', '0'], true)) {
            $inactiveVehicles = GeocomApiData::allRecords($api, '/vehiculos', [
                'estado' => 'inactivos',
                'per_page' => 100,
            ]);
            $uniqueVehicles = [];
            $vehiclesWithoutId = [];
            foreach ([...$vehicles, ...$inactiveVehicles] as $vehicle) {
                if (! array_key_exists('id', $vehicle)) {
                    $vehiclesWithoutId[] = $vehicle;
                    continue;
                }

                $uniqueVehicles[(string) $vehicle['id']] ??= $vehicle;
            }
            $vehicles = [...array_values($uniqueVehicles), ...$vehiclesWithoutId];
        }

        $plateFilter = Str::lower(trim((string) ($filters['placa'] ?? '')));
        $searchFilter = Str::lower(trim((string) ($filters['buscar'] ?? '')));
        $fuelFilter = Str::lower(trim((string) ($filters['tipo_combustible'] ?? '')));
        $activeFilter = $filters['activo'];
        $vehicles = array_values(array_filter($vehicles, function ($vehicle) use ($plateFilter, $searchFilter, $fuelFilter, $activeFilter) {
            $plate = Str::lower((string) ($vehicle['placa'] ?? ''));
            if ($plateFilter !== '' && ! str_contains($plate, $plateFilter)) {
                return false;
            }

            if ($searchFilter !== '') {
                $searchable = implode(' ', array_filter([
                    $plate,
                    Str::lower((string) ($vehicle['marca'] ?? '')),
                    Str::lower((string) ($vehicle['modelo'] ?? '')),
                    (string) ($vehicle['anio'] ?? ''),
                ], fn ($value) => $value !== ''));
                if (! str_contains($searchable, $searchFilter)) {
                    return false;
                }
            }

            if ($fuelFilter !== '') {
                $fuel = Str::lower(trim((string) ($vehicle['tipo_combustible'] ?? '')));
                if ($fuel === 'gs lpg') {
                    return false;
                }

                $matchesFuel = $fuelFilter === 'gasolina'
                    ? in_array($fuel, ['gasolina', 'super', 'regular'], true)
                    : $fuel === $fuelFilter;
                if (! $matchesFuel) {
                    return false;
                }
            }

            $isActive = filter_var($vehicle['activo'] ?? true, FILTER_VALIDATE_BOOLEAN);
            if ($activeFilter === '1' && ! $isActive) {
                return false;
            }
            if ($activeFilter === '0' && $isActive) {
                return false;
            }

            return true;
        }));
        foreach ($vehicles as &$vehicle) {
            if (! empty($vehicle['foto_url']) && ! empty($vehicle['id'])) {
                $vehicle['foto_url'] = route('web.vehiculos.ver-foto', ['id' => $vehicle['id']], false); // relativa: ver OrdenWebController::normalizeEvidenceUrls
            }
        }
        unset($vehicle);

        return Inertia::render('Vehiculos/Index', [
            'vehiculos' => GeocomApiData::paginateCollection(
                $vehicles,
                $perPage,
                $currentPage,
                $request->url(),
                $request->except('page')
            ),
            'filtros' => $filters,
            'server_filtering' => true,
        ]);
    }

    public function store(Request $request, GeocomApiClient $api)
    {
        $data = $request->validate([
            'placa' => ['required', 'string', 'max:15'],
            'marca' => ['required', 'string', 'max:50'],
            'modelo' => ['required', 'string', 'max:80'],
            'anio' => ['nullable', 'integer', 'between:1980,2100'],
            'tipo_combustible' => ['sometimes', 'in:diesel,gasolina'],
            'rendimiento_km_litro' => ['required', 'numeric', 'between:0.01,99.99'],
            'kilometraje_inicial' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);
        $photo = $data['foto'] ?? null;
        unset($data['foto']);
        $response = $api->post('/vehiculos', $data);

        if ($photo) {
            $vehicle = GeocomApiData::value($response->json());
            $vehicleId = $vehicle['id'] ?? null;
            if (! $vehicleId) {
                throw new RuntimeException('GESTCOM no devolvió el identificador del vehículo creado; no se pudo asociar la fotografía.');
            }

            $api->post("/vehiculos/{$vehicleId}/foto", ['foto' => $photo], true);
        }

        return back()->with('success', $photo
            ? 'El vehículo y su fotografía fueron creados en GESTCOM.'
            : 'El vehículo fue creado en GESTCOM.');
    }

    public function update(Request $request, string $id, GeocomApiClient $api)
    {
        $data = $request->validate([
            'placa' => ['sometimes', 'required', 'string', 'max:15'],
            'marca' => ['sometimes', 'required', 'string', 'max:50'],
            'modelo' => ['sometimes', 'required', 'string', 'max:80'],
            'anio' => ['nullable', 'integer', 'between:1980,2100'],
            'tipo_combustible' => ['sometimes', 'in:diesel,gasolina'],
            'rendimiento_km_litro' => ['sometimes', 'numeric', 'between:0.01,99.99'],
            'activo' => ['sometimes', 'boolean'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);
        $photo = $data['foto'] ?? null;
        unset($data['foto']);
        if (array_key_exists('activo', $data)) {
            $data['activo'] = filter_var($data['activo'], FILTER_VALIDATE_BOOLEAN);
        }
        $api->put("/vehiculos/{$id}", $data);

        if ($photo) {
            $api->post("/vehiculos/{$id}/foto", ['foto' => $photo], true);
        }

        return back()->with('success', $photo
            ? 'El vehículo y su fotografía fueron actualizados en GESTCOM.'
            : 'El vehículo fue actualizado en GESTCOM.');
    }

    public function destroy(string $id, GeocomApiClient $api)
    {
        $api->delete("/vehiculos/{$id}");

        return back()->with('success', 'El vehículo fue desactivado en GESTCOM.');
    }

    public function subirFoto(Request $request, string $id, GeocomApiClient $api)
    {
        $request->validate(['foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120']]);
        $api->post("/vehiculos/{$id}/foto", ['foto' => $request->file('foto')], true);

        return back()->with('success', 'La fotografía del vehículo se subió a GESTCOM.');
    }

    public function verFoto(string $id, GeocomApiClient $api)
    {
        $response = $api->get("/vehiculos/{$id}/foto");

        return response($response->body(), $response->status(), [
            'Content-Type' => $response->header('Content-Type', 'application/octet-stream'),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
