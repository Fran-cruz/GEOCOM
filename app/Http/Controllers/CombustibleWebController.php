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
            'tipo_combustible' => ['nullable', 'in:regular,super,diesel'],
        ]);
        $fuelFilter = $filters['tipo_combustible'] ?? $filters['combustible'] ?? null;
        if ($fuelFilter !== null) {
            $filters['combustible'] = $fuelFilter;
        }
        $currentPrices = GeocomApiData::records($api->get('/combustibles', array_filter([
            'ciudad' => $filters['ciudad'] ?? null,
        ]))->json());
        $currentPrices = array_values(array_filter(array_map(function ($price) {
            $price['combustible'] = $price['combustible'] ?? $price['tipo_combustible'] ?? '';

            return $price;
        }, $currentPrices), fn ($price) => in_array($price['combustible'], ['super', 'regular', 'diesel'], true)
            && (! isset($filters['ciudad']) || ($price['ciudad'] ?? null) === $filters['ciudad'])
            && (! $fuelFilter || $price['combustible'] === $fuelFilter)));
        $historyRows = [];
        foreach (['san_pedro_sula', 'tegucigalpa'] as $city) {
            $history = $api->get('/combustibles/historial', [
                'ciudad' => $city,
                'semanas' => 12,
            ])->json();
            $records = GeocomApiData::list($history);

            if ($records !== []) {
                foreach ($records as $record) {
                    $record['ciudad'] = $record['ciudad'] ?? $city;
                    $record['combustible'] = $record['combustible'] ?? $record['tipo_combustible'] ?? '';
                    $historyRows[] = $record;
                }

                continue;
            }

            foreach ($history['semanas'] ?? [] as $week) {
                foreach (['super', 'regular', 'diesel'] as $fuel) {
                    if (isset($week[$fuel])) {
                        $historyRows[] = [
                            'id' => $city.'-'.$week['vigente_desde'].'-'.$fuel,
                            'ciudad' => $city,
                            'combustible' => $fuel,
                            'precio' => $week[$fuel],
                            'variacion' => null,
                            'fuente' => 'Railway',
                            'estado' => 'vigente',
                            'vigente_desde' => $week['vigente_desde'],
                        ];
                    }
                }
            }
        }
        $historyRows = collect($historyRows)->filter(fn ($price) => (! $fuelFilter || $price['combustible'] === $fuelFilter)
                && (! isset($filters['ciudad']) || $price['ciudad'] === $filters['ciudad']))
            ->sortByDesc('vigente_desde')
            ->values()
            ->all();
        $historyPagination = GeocomApiData::paginateCollection(
            $historyRows,
            10,
            $request->integer('page', 1),
            $request->url(),
            $request->except('page')
        );

        return Inertia::render('Combustibles/Index', [
            'precios' => $historyPagination,
            'precios_vigentes' => $currentPrices,
            'ultima_vigencia' => collect($currentPrices)->max('vigente_desde'),
            'historial' => $historyPagination,
            'ejecuciones' => [],
            'revisiones' => [],
            'filtros' => $filters,
            'puede_editar' => $request->user()?->tieneRol('admin') ?? false,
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
