<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Conductor;
use App\Models\Solicitud;
use App\Notifications\SolicitudEditada;
use App\Support\ReglasEntrada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SolicitudController extends Controller
{
    public function index(Request $request)
    {
        $consulta = Solicitud::with(['conductor.usuario:id,name', 'vehiculo'])->latest();

        // Si quien consulta es conductor, solo ve las suyas
        if ($conductor = $request->user()->conductor) {
            $consulta->where('conductor_id', $conductor->id);
        }

        return $consulta->paginate(15);
    }

    // El conductor crea una solicitud de combustible.
    // No marca si es foránea: lo indica en la descripción y lo decide el admin al aprobar.
    public function store(Request $request)
    {
        $conductor = $request->user()->conductor;
        abort_unless($conductor && $conductor->activo, 403, 'Solo un conductor activo puede generar solicitudes.');

        $datos = $request->validate([
            'tipo_destino'          => 'required|in:vehiculo,mgp,ambos',
            // required_if: vehículo obligatorio si el destino incluye vehículo; MGP igual con su descripción
            'vehiculo_id'           => 'required_if:tipo_destino,vehiculo,ambos|nullable|exists:vehiculos,id',
            'descripcion_mgp'       => 'required_if:tipo_destino,mgp,ambos|nullable|string|min:3|max:150',
            'descripcion_actividad' => 'required|string|min:5|max:1000',
        ], ReglasEntrada::MENSAJES);

        // Se bloquea la fila del conductor para que dos envíos casi simultáneos no pasen los dos
        $solicitud = DB::transaction(function () use ($conductor, $datos) {
            Conductor::lockForUpdate()->findOrFail($conductor->id);

            abort_if(
                Solicitud::conductorTienePendiente($conductor->id),
                422,
                'Ya tienes una solicitud pendiente. Espera a que sea aprobada o rechazada antes de crear otra.'
            );

            return Solicitud::create($datos + ['conductor_id' => $conductor->id]);
        });

        return response()->json($solicitud->load('vehiculo'), 201);
    }

    // Una solicitud pendiente la edita su conductor (la suya) o el admin (cualquiera).
    // Solo el admin puede marcarla como foránea.
    public function update(Request $request, string $id)
    {
        $usuario = $request->user();
        $esAdmin = $usuario->can('admin');
        $conductor = $usuario->conductor;

        if (! $esAdmin) {
            abort_unless($conductor && $conductor->activo, 403, 'Solo un conductor activo puede editar solicitudes.');
        }

        $solicitud = Solicitud::findOrFail($id);

        abort_if(! $esAdmin && $solicitud->conductor_id !== $conductor->id, 403);
        abort_unless($solicitud->estado === 'pendiente', 422, 'Solo se pueden editar solicitudes pendientes.');

        $datos = $request->validate([
            'tipo_destino'          => 'required|in:vehiculo,mgp,ambos',
            'vehiculo_id'           => 'required_if:tipo_destino,vehiculo,ambos|nullable|exists:vehiculos,id',
            'descripcion_mgp'       => 'required_if:tipo_destino,mgp,ambos|nullable|string|min:3|max:150',
            'descripcion_actividad' => 'required|string|min:5|max:1000',
            // Del conductor se ignora (sin error, por compatibilidad con la app); solo el admin la fija
            ...($esAdmin ? ['es_foranea' => 'sometimes|boolean'] : []),
        ], ReglasEntrada::MENSAJES);

        $auditoria = null;

        $actual = DB::transaction(function () use ($solicitud, $datos, $esAdmin, &$auditoria) {
            $actual = Solicitud::lockForUpdate()->findOrFail($solicitud->id);
            abort_unless($actual->estado === 'pendiente', 422, 'Solo se pueden editar solicitudes pendientes.');

            $antes = $actual->only(['tipo_destino', 'vehiculo_id', 'descripcion_mgp', 'descripcion_actividad', 'es_foranea']);

            $actual->update([
                'tipo_destino'          => $datos['tipo_destino'],
                'vehiculo_id'           => in_array($datos['tipo_destino'], ['vehiculo', 'ambos'], true)
                    ? ($datos['vehiculo_id'] ?? null)
                    : null,
                'descripcion_mgp'       => in_array($datos['tipo_destino'], ['mgp', 'ambos'], true)
                    ? ($datos['descripcion_mgp'] ?? null)
                    : null,
                'descripcion_actividad' => $datos['descripcion_actividad'],
                'es_foranea'            => $datos['es_foranea'] ?? $actual->es_foranea,
            ]);

            // Se registra después de confirmar la transacción para no invalidarla si el registro falla
            if ($esAdmin) {
                $auditoria = ['cambios' => Auditoria::diferencias($antes, $actual->only(array_keys($antes)))];
            }

            return $actual;
        });

        if ($auditoria) {
            Auditoria::registrar('solicitud.editada', $actual, $auditoria);

            // El conductor se entera de que el admin cambió su solicitud
            if ($auditoria['cambios']) {
                try {
                    $actual->conductor->usuario->notify(new SolicitudEditada($actual));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return response()->json($actual->fresh('vehiculo'));
    }

    // El admin rechaza una solicitud pendiente. No se genera orden.
    public function rechazar(string $id)
    {
        $solicitud = Solicitud::findOrFail($id);

        abort_unless(
            $solicitud->estado === 'pendiente',
            422,
            'Solo se pueden rechazar solicitudes pendientes.'
        );

        $actualizada = Solicitud::whereKey($solicitud->id)->where('estado', 'pendiente')
            ->update(['estado' => 'rechazada']);
        abort_unless($actualizada, 422, 'Solo se pueden rechazar solicitudes pendientes.');

        return response()->json($solicitud->fresh(['conductor.usuario:id,name', 'vehiculo']));
    }

    public function show(Request $request, string $id)
    {
        $solicitud = Solicitud::findOrFail($id);

        // Un conductor no puede ver solicitudes de otro
        $conductor = $request->user()->conductor;
        abort_if($conductor && $solicitud->conductor_id !== $conductor->id, 403);

        return $solicitud->load('conductor.usuario:id,name', 'vehiculo', 'orden');
    }
}
