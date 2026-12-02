<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConductorWebController extends Controller
{
    public function index(GeocomApiClient $api)
    {
        return Inertia::render('Conductores/Index', [
            'conductores' => GeocomApiData::paginate(
                $api->get('/conductores', ['per_page' => 15])->json(),
                15
            ),
        ]);
    }

    public function store(Request $request, GeocomApiClient $api)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'contrasena' => ['required', 'string', 'min:8'],
            'telefono' => ['required', 'string', 'max:20'],
            'cargo' => ['required', 'string', 'max:100'],
        ]);
        $api->post('/conductores', $data);

        return back()->with('success', 'El conductor fue creado en GEOCOM.');
    }

    public function update(Request $request, string $id, GeocomApiClient $api)
    {
        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'correo' => ['sometimes', 'required', 'email'],
            'contrasena' => ['sometimes', 'nullable', 'string', 'min:8'],
            'telefono' => ['sometimes', 'required', 'string', 'max:20'],
            'cargo' => ['sometimes', 'required', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
        ]);
        $api->put("/conductores/{$id}", $data);

        return back()->with('success', 'El conductor fue actualizado en GEOCOM.');
    }

    public function destroy(string $id, GeocomApiClient $api)
    {
        $api->delete("/conductores/{$id}");

        return back()->with('success', 'El conductor fue desactivado en GEOCOM.');
    }
}
