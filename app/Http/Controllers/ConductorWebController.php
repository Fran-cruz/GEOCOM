<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;

class ConductorWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'cargo' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:activo,inactivo'],
        ]);
        $currentPage = max(1, $request->integer('page', 1));
        $perPage = 15;
        $payload = $api->get('/conductores', [
            'page' => $currentPage,
            'per_page' => $perPage,
        ])->json();
        $allConductores = collect($filters
            ? GeocomApiData::allRecords($api, '/conductores', ['per_page' => $perPage])
            : GeocomApiData::records($payload));
        $cargos = $allConductores->pluck('cargo')->filter()->unique()->sort()->values()->all();

        if ($filters) {
            $search = mb_strtolower(trim($filters['buscar'] ?? ''), 'UTF-8');
            $filteredConductores = $allConductores->filter(function (array $conductor) use ($filters, $search) {
                $name = $conductor['usuario']['name'] ?? '';
                $email = $conductor['usuario']['email'] ?? '';
                $text = mb_strtolower(implode(' ', [$name, $email, $conductor['telefono'] ?? '']), 'UTF-8');
                $active = filter_var($conductor['activo'] ?? false, FILTER_VALIDATE_BOOLEAN);

                return (! $search || str_contains($text, $search))
                    && (! isset($filters['cargo']) || $conductor['cargo'] === $filters['cargo'])
                    && (! isset($filters['estado'])
                        || ($filters['estado'] === 'activo' ? $active : ! $active));
            })->values();

            $conductores = new LengthAwarePaginator(
                $filteredConductores->forPage($currentPage, $perPage)->values(),
                $filteredConductores->count(),
                $perPage,
                $currentPage,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $conductores = GeocomApiData::paginate($payload, $perPage);
        }

        return Inertia::render('Conductores/Index', [
            'conductores' => $conductores,
            'filtros' => $filters,
            'cargos' => $cargos,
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

        return back()->with('success', 'El conductor fue creado en GESTCOM.');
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

        return back()->with('success', 'El conductor fue actualizado en GESTCOM.');
    }

    public function destroy(string $id, GeocomApiClient $api)
    {
        $api->delete("/conductores/{$id}");

        return back()->with('success', 'El conductor fue desactivado en GESTCOM.');
    }
}
