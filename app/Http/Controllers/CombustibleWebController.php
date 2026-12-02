<?php

namespace App\Http\Controllers;

use App\Services\GeocomApiClient;
use App\Support\GeocomApiData;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CombustibleWebController extends Controller
{
    public function index(Request $request, GeocomApiClient $api)
    {
        $filters = $request->validate([
            'ciudad' => ['nullable', 'in:tegucigalpa,san_pedro_sula'],
            'combustible' => ['nullable', 'in:regular,super,diesel'],
        ]);
        $currentPrices = GeocomApiData::records($api->get('/combustibles', array_filter([
            'ciudad' => $filters['ciudad'] ?? null,
        ]))->json());
        $currentPrices = array_values(array_filter($currentPrices, fn ($price) => in_array(
            $price['combustible'] ?? '',
            ['super', 'regular', 'diesel'],
            true
        )));
        $histories = [];
        foreach (['san_pedro_sula', 'tegucigalpa'] as $city) {
            $histories[$city] = $api->get('/combustibles/historial', [
                'ciudad' => $city,
                'semanas' => 12,
            ])->json();
        }
        $historyRows = collect($histories)->flatMap(function ($history, $city) {
            return collect($history['semanas'] ?? [])->flatMap(function ($week) use ($city) {
                return collect(['super', 'regular', 'diesel'])
                    ->filter(fn ($fuel) => isset($week[$fuel]))
                    ->map(fn ($fuel) => [
                        'id' => $city.'-'.$week['vigente_desde'].'-'.$fuel,
                        'ciudad' => $city,
                        'combustible' => $fuel,
                        'precio' => $week[$fuel],
                        'variacion' => null,
                        'fuente' => 'Railway',
                        'estado' => 'vigente',
                        'vigente_desde' => $week['vigente_desde'],
                    ]);
            });
        })->filter(fn ($price) => (! isset($filters['combustible']) || $price['combustible'] === $filters['combustible'])
                && (! isset($filters['ciudad']) || $price['ciudad'] === $filters['ciudad']))
            ->sortByDesc('vigente_desde')
            ->values()
            ->all();

        return Inertia::render('Combustibles/Index', [
            'precios' => GeocomApiData::paginate($historyRows, 30),
            'precios_vigentes' => $currentPrices,
            'ultima_vigencia' => collect($currentPrices)->max('vigente_desde'),
            'historial' => $histories,
            'ejecuciones' => [],
            'revisiones' => [],
            'filtros' => $filters,
            'puede_editar' => $request->user()?->hasRole('admin') ?? false,
            'correccion_disponible' => false,
        ]);
    }

    public function actualizar(Request $request, string $id)
    {
        $request->validate([
            'precio' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        return back()->with('error', 'Railway todavía no publica un endpoint para corregir tarifas. No se modificó ningún dato.');
    }
}
