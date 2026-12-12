<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\RendimientoVehiculo;
use App\Models\Vehiculo;
use App\Services\RendimientoVehiculoService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RendimientoVehiculoController extends Controller
{
    private const LIMITE_MAXIMO = 100;

    // Historial del vehículo (para la gráfica): de la lectura más antigua a la más reciente,
    // limitado a las últimas ?limite= (máximo 100).
    public function index(Request $request, string $id)
    {
        $limite = $request->validate(['limite' => 'sometimes|integer|min:1'])['limite'] ?? self::LIMITE_MAXIMO;
        $limite = min((int) $limite, self::LIMITE_MAXIMO);

        $vehiculo = Vehiculo::findOrFail($id);

        $filas = RendimientoVehiculo::with('detalleOrden.orden:id,numero_orden')
            ->where('vehiculo_id', $vehiculo->id)
            ->orderByDesc('fecha_lectura')->orderByDesc('id')
            ->limit($limite)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'vehiculo' => [
                'id'                   => $vehiculo->id,
                'placa'                => $vehiculo->placa,
                'rendimiento_km_litro' => $vehiculo->rendimiento_km_litro,
            ],
            'data' => $filas->map(fn (RendimientoVehiculo $fila) => [
                'id'                   => $fila->id,
                'orden_id'             => $fila->detalleOrden?->orden_id,
                'numero_orden'         => $fila->detalleOrden?->orden?->numero_orden,
                'detalle_orden_id'     => $fila->detalle_orden_id,
                'fecha_lectura'        => $fila->fecha_lectura,
                'kilometraje'          => $fila->kilometraje,
                'km_recorridos'        => $fila->km_recorridos,
                'litros_base'          => $fila->litros_base,
                'rendimiento_km_litro' => $fila->rendimiento_km_litro,
                'origen'               => $fila->origen,
                'valido'               => $fila->valido,
                'nota'                 => $fila->nota,
            ]),
        ]);
    }

    // El admin corrige una lectura (km mal escrito) o la marca como no válida para el promedio.
    public function corregir(Request $request, string $id, RendimientoVehiculoService $servicio)
    {
        $datos = $request->validate([
            'kilometraje' => 'sometimes|integer|min:0|max:9999999',
            'valido'      => 'sometimes|boolean',
            'nota'        => 'required|string|min:5|max:500',
        ], [
            'nota.required' => 'Indica el motivo de la corrección.',
            'nota.min'      => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        if (! array_key_exists('kilometraje', $datos) && ! array_key_exists('valido', $datos)) {
            throw ValidationException::withMessages(['kilometraje' => ['Indica el kilometraje o si la lectura es válida.']]);
        }

        $fila = RendimientoVehiculo::findOrFail($id);
        $vehiculo = Vehiculo::findOrFail($fila->vehiculo_id);

        $antes = $fila->only(['kilometraje', 'km_recorridos', 'litros_base', 'rendimiento_km_litro', 'valido', 'origen']);
        $vigenteAntes = $vehiculo->rendimiento_km_litro;

        // El km corregido debe quedar entre la lectura anterior y la siguiente del vehículo
        if (array_key_exists('kilometraje', $datos)) {
            $nuevo = (int) $datos['kilometraje'];
            $anterior = $fila->origen === 'inicial' ? null : $servicio->vecina($fila, 'anterior'); // una base puede reiniciar el odómetro
            $siguiente = $servicio->vecina($fila, 'siguiente');

            if ($anterior && $nuevo < $anterior->kilometraje) {
                throw ValidationException::withMessages(['kilometraje' => ["El kilometraje no puede ser menor a la lectura anterior ({$anterior->kilometraje} km)."]]);
            }
            if ($siguiente && $nuevo > $siguiente->kilometraje) {
                throw ValidationException::withMessages(['kilometraje' => ["El kilometraje no puede ser mayor a la lectura siguiente ({$siguiente->kilometraje} km)."]]);
            }
        }

        // Una base (lectura inicial) sigue siendo base aunque se corrija su km: no se calcula contra nada
        $fila->update([
            'kilometraje'   => $datos['kilometraje'] ?? $fila->kilometraje,
            'origen'        => $fila->origen === 'inicial' ? 'inicial' : 'corregido',
            'corregido_por' => $request->user()->id,
            'nota'          => $datos['nota'],
        ]);

        // valido: el admin lo decide solo si lo envió; si no, lo vuelve a fijar el cálculo
        $servicio->recalcularCadena($vehiculo, $fila, $datos['valido'] ?? null);

        $fila = $fila->fresh();
        $despues = $fila->only(array_keys($antes));
        $vehiculo->refresh();

        // Después de la transacción, para que un fallo del registro no deshaga la corrección
        Auditoria::registrar(
            $request,
            'rendimiento.corregido',
            'rendimiento_vehiculo',
            $fila->id,
            $antes + ['rendimiento_vigente' => $vigenteAntes],
            $despues + ['rendimiento_vigente' => $vehiculo->rendimiento_km_litro],
            $datos['nota']
        );

        return response()->json($fila);
    }
}
