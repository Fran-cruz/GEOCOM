<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GasolineraWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        return Inertia::render('Gasolineras/Index', [
            'gasolineras' => GeocomApiData::paginate(
                $api->get('/gasolineras', [
                    'per_page' => 30,
                    'page' => $request->integer('page', 1),
                ])->json(),
                30
            ),
            'codigosQr' => collect(GeocomApiData::allRecords($api, '/gasolineras', ['per_page' => 100]))
                ->pluck('codigo_qr')
                ->filter(fn ($codigo) => is_string($codigo) && trim($codigo) !== '')
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request, GeocomApiClient $api)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'codigo_qr' => ['nullable', 'string', 'max:100'],
            'requiere_qr' => ['sometimes', 'boolean'],
        ]);
        $api->post('/gasolineras', $data);

        return back()->with('success', 'La gasolinera fue creada en GESTCOM.');
    }

    public function update(Request $request, string $id, GeocomApiClient $api)
    {
        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:100'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'codigo_qr' => ['sometimes', 'nullable', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'requiere_qr' => ['sometimes', 'boolean'],
        ]);
        $api->put("/gasolineras/{$id}", $data);

        return back()->with('success', 'La gasolinera fue actualizada en GESTCOM.');
    }

    public function destroy(string $id, GeocomApiClient $api)
    {
        $api->delete("/gasolineras/{$id}");

        return back()->with('success', 'La gasolinera fue desactivada en GESTCOM.');
    }
}
