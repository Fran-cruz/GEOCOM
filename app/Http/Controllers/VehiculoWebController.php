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
            'placa' => ['nullable', 'string', 'max:100'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo_combustible' => ['nullable', 'in:diesel,gasolina'],
            'activo' => ['nullable', 'in:1,0'],
        ]);
        $payload = $api->get('/vehiculos', [
            ...$filters,
            'incluir_inactivos' => 1,
            'per_page' => 30,
            'page' => $request->integer('page', 1),
        ])->json();
        $vehicles = GeocomApiData::records($payload);
        foreach ($vehicles as &$vehicle) {
            if (! empty($vehicle['foto_url']) && ! empty($vehicle['id'])) {
                $vehicle['foto_url'] = route('web.vehiculos.ver-foto', ['id' => $vehicle['id']]);
            }
        }
        unset($vehicle);
        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload['data'] = $vehicles;
        } else {
            $payload = $vehicles;
        }

        return Inertia::render('Vehiculos/Index', [
            'vehiculos' => GeocomApiData::paginate($payload, 30),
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
