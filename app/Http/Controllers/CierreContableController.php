<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\ConciliacionContable;
use App\Models\DetalleOrden;
use App\Models\Evidencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CierreContableController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:pendiente,cerrada'],
        ]);
        $detallesCompletados = DetalleOrden::whereHas('orden', fn ($query) => $query
            ->whereIn('estado', ['completada', 'completada_tarde']));

        $detalles = (clone $detallesCompletados)
            ->with([
                'orden.conductor.usuario:id,name',
                'orden.gasolinera:id,nombre',
                'vehiculo:id,placa',
                'evidencias:id,detalle_orden_id,tipo',
                'conciliacion.registrador:id,name',
                'conciliacion.cerrador:id,name',
                'conciliacion.reaperturador:id,name',
            ])
            ->when($filtros['estado'] ?? null, function ($query, $estado) {
                if ($estado === 'cerrada') {
                    $query->whereHas('conciliacion', fn ($conciliacion) => $conciliacion->where('estado', 'cerrada'));
                } else {
                    $query->whereDoesntHave('conciliacion', fn ($conciliacion) => $conciliacion->where('estado', 'cerrada'));
                }
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('CierreContable/Index', [
            'detalles' => $detalles,
            'filtros' => $filtros,
            'resumen' => [
                'pendientes' => (clone $detallesCompletados)
                    ->whereDoesntHave('conciliacion', fn ($query) => $query->where('estado', 'cerrada'))
                    ->count(),
                'cerradas' => (clone $detallesCompletados)
                    ->whereHas('conciliacion', fn ($query) => $query->where('estado', 'cerrada'))
                    ->count(),
                'monto_contabilizado' => (float) ConciliacionContable::where('estado', 'cerrada')->sum('monto_real'),
            ],
            'puede_cerrar' => $request->user()->can('contabilidad'),
            'puede_reabrir' => $request->user()->can('admin'),
        ]);
    }

    public function guardar(Request $request, string $detalleId)
    {
        $datos = $request->validate([
            'monto_real' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'motivo_diferencia' => ['nullable', 'string', 'max:1000'],
        ]);

        $detalle = DB::transaction(function () use ($request, $detalleId, $datos) {
            $detalle = DetalleOrden::whereKey($detalleId)->lockForUpdate()->firstOrFail();
            abort_unless(
                in_array($detalle->orden()->value('estado'), ['completada', 'completada_tarde'], true),
                422,
                'Solo se pueden registrar importes de órdenes completadas.'
            );
            $conciliacion = ConciliacionContable::where('detalle_orden_id', $detalle->id)
                ->lockForUpdate()
                ->first();
            abort_if($conciliacion?->estado === 'cerrada', 422, 'La conciliación está cerrada y no puede modificarse.');

            $diferencia = round(abs((float) $datos['monto_real'] - (float) $detalle->monto), 2);
            if ($diferencia > 0 && blank($datos['motivo_diferencia'] ?? null)) {
                throw ValidationException::withMessages([
                    'motivo_diferencia' => 'Indica el motivo de la diferencia con el monto autorizado.',
                ]);
            }

            $anteriores = $conciliacion?->only(['monto_real', 'motivo_diferencia', 'estado']);
            $valores = [
                'monto_real' => $datos['monto_real'],
                'motivo_diferencia' => $diferencia > 0 ? trim($datos['motivo_diferencia']) : null,
                'estado' => 'pendiente',
                'registrado_por' => $request->user()->id,
            ];
            if ($conciliacion) {
                $conciliacion->update($valores);
            } else {
                $conciliacion = ConciliacionContable::create([
                    ...$valores,
                    'detalle_orden_id' => $detalle->id,
                ]);
            }

            Auditoria::registrar(
                $request,
                'contabilidad.registrar_importe',
                'conciliacion_contable',
                $conciliacion->id,
                $anteriores,
                $conciliacion->only(['monto_real', 'motivo_diferencia', 'estado']),
                $valores['motivo_diferencia']
            );

            return $detalle;
        });

        return back()->with('success', 'El importe contable fue guardado.');
    }

    public function cerrar(Request $request, string $detalleId)
    {
        DB::transaction(function () use ($request, $detalleId) {
            $detalle = DetalleOrden::with('evidencias')
                ->whereKey($detalleId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                in_array($detalle->orden()->value('estado'), ['completada', 'completada_tarde'], true),
                422,
                'Solo se pueden cerrar órdenes completadas.'
            );
            $conciliacion = ConciliacionContable::where('detalle_orden_id', $detalle->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_if($conciliacion->estado === 'cerrada', 422, 'La conciliación ya está cerrada.');
            abort_if($conciliacion->monto_real === null, 422, 'Registra el importe real antes de cerrar.');

            $faltantes = array_diff(
                Evidencia::TIPOS,
                $detalle->evidencias->pluck('tipo')->unique()->all()
            );
            abort_if($faltantes, 422, 'Faltan evidencias obligatorias: '.implode(', ', $faltantes).'.');

            $anteriores = $conciliacion->only(['estado', 'cerrado_por', 'cerrada_en']);
            $conciliacion->update([
                'estado' => 'cerrada',
                'cerrado_por' => $request->user()->id,
                'cerrada_en' => now(),
            ]);
            Auditoria::registrar(
                $request,
                'contabilidad.cerrar',
                'conciliacion_contable',
                $conciliacion->id,
                $anteriores,
                $conciliacion->only(['estado', 'cerrado_por', 'cerrada_en'])
            );
        });

        return back()->with('success', 'La conciliación contable fue cerrada.');
    }

    public function reabrir(Request $request, string $detalleId)
    {
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $detalleId, $datos) {
            $conciliacion = ConciliacionContable::where('detalle_orden_id', $detalleId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($conciliacion->estado === 'cerrada', 422, 'Solo se pueden reabrir conciliaciones cerradas.');

            $anteriores = $conciliacion->only(['estado', 'cerrado_por', 'cerrada_en']);
            $conciliacion->update([
                'estado' => 'pendiente',
                'cerrado_por' => null,
                'cerrada_en' => null,
                'reabierto_por' => $request->user()->id,
                'motivo_reapertura' => trim($datos['motivo']),
                'reabierta_en' => now(),
            ]);
            Auditoria::registrar(
                $request,
                'contabilidad.reabrir',
                'conciliacion_contable',
                $conciliacion->id,
                $anteriores,
                $conciliacion->only(['estado', 'reabierto_por', 'motivo_reapertura', 'reabierta_en']),
                $datos['motivo']
            );
        });

        return back()->with('success', 'La conciliación fue reabierta.');
    }
}
