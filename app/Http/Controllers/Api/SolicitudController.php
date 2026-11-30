<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Solicitud;
use Illuminate\Http\Request;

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

    // El conductor crea una solicitud de combustible
    public function store(Request $request)
    {
        $conductor = $request->user()->conductor;
        abort_unless($conductor && $conductor->activo, 403, 'Solo un conductor activo puede generar solicitudes.');

        $datos = $request->validate([
            'tipo_destino'          => 'required|in:vehiculo,mgp,ambos',
            // required_if: vehículo obligatorio si el destino incluye vehículo; MGP igual con su descripción
            'vehiculo_id'           => 'required_if:tipo_destino,vehiculo,ambos|nullable|exists:vehiculos,id',
            'descripcion_mgp'       => 'required_if:tipo_destino,mgp,ambos|nullable|string|max:150',
            'descripcion_actividad' => 'required|string|max:1000',
            'es_foranea'            => 'sometimes|boolean',
        ]);

        $solicitud = Solicitud::create([
            'conductor_id' => $conductor->id,
            'tipo_destino' => $datos['tipo_destino'],
            'vehiculo_id' => in_array($datos['tipo_destino'], ['vehiculo', 'ambos'], true)
                ? ($datos['vehiculo_id'] ?? null)
                : null,
            'descripcion_mgp' => in_array($datos['tipo_destino'], ['mgp', 'ambos'], true)
                ? ($datos['descripcion_mgp'] ?? null)
                : null,
            'descripcion_actividad' => $datos['descripcion_actividad'],
        ]);

        return response()->json($solicitud->load('vehiculo'), 201);
    }

    public function update(Request $request, string $id)
    {
        $conductor = $request->user()->conductor;
        abort_unless($conductor && $conductor->activo, 403, 'Solo un conductor activo puede editar solicitudes.');

        $solicitud = Solicitud::findOrFail($id);

        abort_if($solicitud->conductor_id !== $conductor->id, 403);
        abort_unless($solicitud->estado === 'pendiente', 422, 'Solo se pueden editar solicitudes pendientes.');

        $datos = $request->validate([
            'tipo_destino'          => 'required|in:vehiculo,mgp,ambos',
            'vehiculo_id'           => 'required_if:tipo_destino,vehiculo,ambos|nullable|exists:vehiculos,id',
            'descripcion_mgp'       => 'required_if:tipo_destino,mgp,ambos|nullable|string|max:150',
            'descripcion_actividad' => 'required|string|max:1000',
            'es_foranea'            => 'sometimes|boolean',
        ]);

        $solicitud->update([
            'tipo_destino'          => $datos['tipo_destino'],
            'vehiculo_id'           => in_array($datos['tipo_destino'], ['vehiculo', 'ambos'], true)
                ? ($datos['vehiculo_id'] ?? null)
                : null,
            'descripcion_mgp'       => in_array($datos['tipo_destino'], ['mgp', 'ambos'], true)
                ? ($datos['descripcion_mgp'] ?? null)
                : null,
            'descripcion_actividad' => $datos['descripcion_actividad'],
            'es_foranea'            => $datos['es_foranea'] ?? $solicitud->es_foranea,
        ]);

        return response()->json($solicitud->fresh('vehiculo'));
    }

    // El admin rechaza una solicitud pendiente. No se genera orden.
    public function rechazar(Request $request, string $id)
    {
        $solicitud = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $id) {
            $solicitud = Solicitud::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($solicitud->estado === 'pendiente', 422, 'Solo se pueden rechazar solicitudes pendientes.');
            $anteriores = $solicitud->only(['estado']);
            $solicitud->update(['estado' => 'rechazada']);
            Auditoria::registrar(
                $request,
                'solicitud.rechazar',
                'solicitud',
                (int) $solicitud->id,
                $anteriores,
                $solicitud->only(['estado'])
            );

            return $solicitud;
        });

        return response()->json($solicitud->load('conductor.usuario:id,name', 'vehiculo'));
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
