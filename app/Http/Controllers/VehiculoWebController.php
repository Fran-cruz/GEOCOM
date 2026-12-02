<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VehiculoWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo_combustible' => ['nullable', 'in:diesel,gasolina'],
            'activo' => ['nullable', 'in:1,0'],
        ]);
        $payload = $api->get('/vehiculos', [
            ...$filters,
            'per_page' => 100,
        ])->json();
        $vehicles = GeocomApiData::records($payload);
        $vehicles = array_values(array_filter($vehicles, function ($vehicle) use ($filters) {
            $term = mb_strtolower($filters['buscar'] ?? '');
            $matchesText = $term === '' || str_contains(mb_strtolower(implode(' ', [
                $vehicle['placa'] ?? '',
                $vehicle['marca'] ?? '',
                $vehicle['modelo'] ?? '',
            ])), $term);
            $matchesFuel = ! isset($filters['tipo_combustible'])
                || ($vehicle['tipo_combustible'] ?? '') === $filters['tipo_combustible'];
            $matchesActive = ! isset($filters['activo'])
                || (bool) ($vehicle['activo'] ?? false) === ($filters['activo'] === '1');

            return $matchesText && $matchesFuel && $matchesActive;
        }));

        return Inertia::render('Vehiculos/Index', [
            'vehiculos' => GeocomApiData::paginate($vehicles, 30),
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
        ]);
        $api->post('/vehiculos', $data);

        return back()->with('success', 'El vehículo fue creado en GEOCOM.');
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
        ]);
        $api->put("/vehiculos/{$id}", $data);

        return back()->with('success', 'El vehículo fue actualizado en GEOCOM.');
    }

    public function destroy(string $id, GeocomApiClient $api)
    {
        $api->delete("/vehiculos/{$id}");

        return back()->with('success', 'El vehículo fue desactivado en GEOCOM.');
    }

    public function subirFoto(Request $request, string $id, GeocomApiClient $api)
    {
        $request->validate(['foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120']]);
        $api->post("/vehiculos/{$id}/foto", ['foto' => $request->file('foto')], true);

        return back()->with('success', 'La fotografía del vehículo se subió a GEOCOM.');
    }
}
