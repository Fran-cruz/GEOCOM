<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Conductor;
use App\Models\Gasolinera;
use App\Models\Solicitud;
use App\Models\Vehiculo;
use App\Http\Controllers\Concerns\ValidatesWebRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SolicitudWebController extends Controller
{
    use ValidatesWebRequests;

    public function index(Request $request)
    {
        $filtros = $this->validateWeb($request, [
            'estado' => ['nullable', 'in:pendiente,aprobada,rechazada'],
            'conductor_id' => ['nullable', 'integer', 'exists:conductores,id'],
            'tipo_destino' => ['nullable', 'in:vehiculo,mgp,ambos'],
            'actividad' => ['nullable', 'string', 'max:255'],
        ], [
            'estado.in' => 'El estado seleccionado no es válido.',
            'conductor_id.exists' => 'El conductor seleccionado no existe.',
            'tipo_destino.in' => 'El destino seleccionado no es válido.',
            'actividad.string' => 'La actividad debe ser texto.',
            'actividad.max' => 'La búsqueda de actividad no puede superar 255 caracteres.',
        ]);

        return Inertia::render('Solicitudes/Index', [
            'solicitudes' => Solicitud::with(['conductor.usuario:id,name,email', 'vehiculo'])
                ->when($filtros['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
                ->when($filtros['conductor_id'] ?? null, fn ($query, $id) => $query->where('conductor_id', $id))
                ->when($filtros['tipo_destino'] ?? null, fn ($query, $destino) => $query->where('tipo_destino', $destino))
                ->when($filtros['actividad'] ?? null, function ($query, $actividad) {
                    $query->where(function ($query) use ($actividad) {
                        $query->where('descripcion_actividad', 'like', '%'.$actividad.'%')
                            ->orWhere('descripcion_mgp', 'like', '%'.$actividad.'%');
                    });
                })
                ->latest()
                ->paginate(15)
                ->withQueryString(),
            'filtros' => $filtros,
            'conductores' => Conductor::query()
                ->with('usuario:id,name')
                ->join('users', 'users.id', '=', 'conductores.usuario_id')
                ->orderBy('users.name')
                ->select('conductores.*')
                ->get(),
            'gasolineras' => Gasolinera::where('activo', true)->orderBy('nombre')->get(),
            'vehiculos' => Vehiculo::where('activo', true)->orderBy('placa')->get(),
        ]);
    }

    public function rechazar(Request $request, string $id)
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $id) {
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
        });

        return back()->with('success', 'La solicitud fue rechazada.');
    }
}
