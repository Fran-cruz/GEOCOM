<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Combustible;
use App\Models\ScraperEjecucion;
use App\Models\ScraperImagen;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CombustibleWebController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'ciudad' => ['nullable', 'in:tegucigalpa,san_pedro_sula'],
            'combustible' => ['nullable', 'in:regular,super,diesel,kerosene,glp_domestico,glp_vehicular'],
        ]);
        $ultimaVigencia = Combustible::max('vigente_desde');

        return Inertia::render('Combustibles/Index', [
            'precios' => Combustible::query()
                ->when($filtros['ciudad'] ?? null, fn ($query, $ciudad) => $query->where('ciudad', $ciudad))
                ->when($filtros['combustible'] ?? null, fn ($query, $combustible) => $query->where('combustible', $combustible))
                ->orderByDesc('vigente_desde')
                ->orderBy('ciudad')
                ->orderBy('combustible')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Combustible $precio) => [
                    ...$precio->toArray(),
                    'vigente_desde' => $precio->vigente_desde?->toDateString(),
                ]),
            'ultima_vigencia' => $ultimaVigencia ? Carbon::parse($ultimaVigencia)->toDateString() : null,
            'ejecuciones' => ScraperEjecucion::orderByDesc('id')->limit(20)->get(),
            'revisiones' => ScraperImagen::where('estado', 'revision')
                ->orderByDesc('procesada_en')
                ->limit(30)
                ->get(),
            'filtros' => $filtros,
            'puede_editar' => $request->user()->can('admin'),
        ]);
    }

    public function actualizar(Request $request, string $id)
    {
        $datos = $request->validate([
            'precio' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $id, $datos) {
            $precio = Combustible::whereKey($id)->lockForUpdate()->firstOrFail();
            $ultimaVigencia = Combustible::max('vigente_desde');
            abort_unless(
                $precio->vigente_desde?->toDateString() === Carbon::parse($ultimaVigencia)->toDateString(),
                422,
                'Solo se puede corregir manualmente la tarifa de vigencia más reciente.'
            );

            $anteriores = $precio->only(['precio', 'fuente', 'estado']);
            $precio->update([
                'precio' => $datos['precio'],
                'fuente' => 'manual',
                'estado' => 'corregido_manual',
            ]);
            Auditoria::registrar(
                $request,
                'combustible.corregir_tarifa',
                'combustible',
                (int) $precio->id,
                $anteriores,
                $precio->only(['precio', 'fuente', 'estado']),
                trim($datos['motivo'])
            );
        });

        return back()->with('success', 'La tarifa vigente fue corregida y auditada.');
    }
}
