<?php

namespace App\Services;

use App\Models\DetalleOrden;
use App\Models\RendimientoVehiculo;
use App\Models\Vehiculo;
use App\Support\EstimadorCombustible;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Calcula el rendimiento real de cada vehículo con el kilometraje que el conductor escribe
// al subir la foto del tablero. Cada lectura se compara con la anterior y los litros de la
// carga anterior; el promedio de las últimas lecturas válidas queda en
// vehiculos.rendimiento_km_litro (el campo que usan el estimador y los reportes).
class RendimientoVehiculoService
{
    public const PROMEDIO_ULTIMOS = 3;
    public const KM_MAX_ENTRE_ORDENES = 2000;

    /**
     * Registra la lectura de una línea de vehículo. Debe llamarse dentro de la transacción
     * de subida de evidencia: si lanza ValidationException, la foto tampoco se guarda.
     */
    public function registrarLectura(Vehiculo $vehiculo, DetalleOrden $detalle, int $km): ?RendimientoVehiculo
    {
        Vehiculo::lockForUpdate()->findOrFail($vehiculo->id);

        $anterior = $this->ultimaLectura($vehiculo->id);

        // Primera lectura: solo sirve de punto de partida
        if (! $anterior) {
            return RendimientoVehiculo::create([
                'vehiculo_id'      => $vehiculo->id,
                'detalle_orden_id' => $detalle->id,
                'kilometraje'      => $km,
                'origen'           => 'inicial',
                'valido'           => false,
                'fecha_lectura'    => now(),
            ]);
        }

        if ($km < $anterior->kilometraje) {
            throw ValidationException::withMessages([
                'kilometraje' => ["El kilometraje no puede ser menor al último registrado ({$anterior->kilometraje} km)."],
            ]);
        }

        if ($km - $anterior->kilometraje > self::KM_MAX_ENTRE_ORDENES) {
            throw ValidationException::withMessages([
                'kilometraje' => ["El kilometraje supera en más de " . self::KM_MAX_ENTRE_ORDENES . " km al último registrado ({$anterior->kilometraje} km). Revisa que esté bien escrito."],
            ]);
        }

        $calculo = $this->calcular($anterior, $km);

        $registro = RendimientoVehiculo::create([
            'vehiculo_id'          => $vehiculo->id,
            'detalle_orden_id'     => $detalle->id,
            'kilometraje'          => $km,
            'km_recorridos'        => $calculo['km_recorridos'],
            'litros_base'          => $calculo['litros_base'],
            'rendimiento_km_litro' => $calculo['rendimiento'],
            'origen'               => 'calculado',
            'valido'               => $calculo['rendimiento'] !== null,
            'fecha_lectura'        => now(),
        ]);

        $this->recalcularVigente($vehiculo);

        return $registro;
    }

    /**
     * Nueva base de la cadena (vehículo nuevo o cambio de tablero). Permite un km menor al anterior.
     */
    public function registrarLecturaInicial(Vehiculo $vehiculo, int $km, ?float $rendimiento = null, ?string $nota = null): RendimientoVehiculo
    {
        return RendimientoVehiculo::create([
            'vehiculo_id'          => $vehiculo->id,
            'kilometraje'          => $km,
            'rendimiento_km_litro' => $rendimiento,
            'origen'               => 'inicial',
            'valido'               => false,
            'fecha_lectura'        => now(),
            'nota'                 => $nota,
        ]);
    }

    /**
     * El rendimiento vigente es el promedio de los últimos registros válidos.
     * Si no hay ninguno, se conserva el valor actual del vehículo.
     */
    public function recalcularVigente(Vehiculo $vehiculo): void
    {
        $valores = RendimientoVehiculo::where('vehiculo_id', $vehiculo->id)
            ->where('valido', true)
            ->whereNotNull('rendimiento_km_litro')
            ->orderByDesc('fecha_lectura')->orderByDesc('id')
            ->limit(self::PROMEDIO_ULTIMOS)
            ->pluck('rendimiento_km_litro');

        if ($valores->isEmpty()) {
            return;
        }

        $promedio = round($valores->avg(), 2);

        Vehiculo::whereKey($vehiculo->id)->update(['rendimiento_km_litro' => $promedio]);
        $vehiculo->rendimiento_km_litro = $promedio;
    }

    /**
     * Después de corregir una fila, vuelve a calcular recorrido, litros y rendimiento de esa fila
     * y de la siguiente del mismo vehículo, y luego el rendimiento vigente.
     * $valido: decisión manual del admin para la fila corregida (null = según el cálculo).
     */
    public function recalcularCadena(Vehiculo $vehiculo, RendimientoVehiculo $desde, ?bool $valido = null): void
    {
        DB::transaction(function () use ($vehiculo, $desde, $valido) {
            Vehiculo::lockForUpdate()->findOrFail($vehiculo->id);

            $this->recalcularFila($desde->fresh(), $valido);

            if ($siguiente = $this->vecina($desde, 'siguiente')) {
                $this->recalcularFila($siguiente);
            }

            $this->recalcularVigente($vehiculo);
        });
    }

    // Fila anterior o siguiente del mismo vehículo (con kilometraje), en el orden de las lecturas
    public function vecina(RendimientoVehiculo $fila, string $lado): ?RendimientoVehiculo
    {
        $consulta = RendimientoVehiculo::where('vehiculo_id', $fila->vehiculo_id)
            ->whereNotNull('kilometraje')
            ->where('id', '!=', $fila->id);

        $fecha = $fila->fecha_lectura;
        $consulta->where(function ($q) use ($fila, $fecha, $lado) {
            $op = $lado === 'anterior' ? '<' : '>';
            $q->where('fecha_lectura', $op, $fecha)
              ->orWhere(fn ($m) => $m->where('fecha_lectura', $fecha)->where('id', $op, $fila->id));
        });

        return $lado === 'anterior'
            ? $consulta->orderByDesc('fecha_lectura')->orderByDesc('id')->first()
            : $consulta->orderBy('fecha_lectura')->orderBy('id')->first();
    }

    private function recalcularFila(RendimientoVehiculo $fila, ?bool $valido = null): void
    {
        // Una base (lectura inicial) no se calcula contra nada
        if ($fila->origen === 'inicial') {
            return;
        }

        $anterior = $this->vecina($fila, 'anterior');
        if (! $anterior) {
            return;
        }

        $calculo = $this->calcular($anterior, (int) $fila->kilometraje);

        // Sin rendimiento no puede contar. Con rendimiento cuenta, salvo que el admin la haya
        // marcado como no válida (fila corregida, con rendimiento y valido = false).
        $descartadaPorAdmin = $fila->origen === 'corregido'
            && $fila->valido === false
            && $fila->rendimiento_km_litro !== null;
        $cuenta = $calculo['rendimiento'] !== null && ($valido ?? ! $descartadaPorAdmin);

        $fila->update([
            'km_recorridos'        => $calculo['km_recorridos'],
            'litros_base'          => $calculo['litros_base'],
            'rendimiento_km_litro' => $calculo['rendimiento'],
            'valido'               => $cuenta,
        ]);
    }

    // Lectura más reciente con kilometraje, cuente o no para el promedio
    public function ultimaLectura(int $vehiculoId): ?RendimientoVehiculo
    {
        return RendimientoVehiculo::where('vehiculo_id', $vehiculoId)
            ->whereNotNull('kilometraje')
            ->orderByDesc('fecha_lectura')->orderByDesc('id')
            ->first();
    }

    /**
     * Calcula recorrido, litros y rendimiento de una lectura frente a la anterior.
     * El rendimiento queda en null (y la fila no cuenta) si falta algún dato o sale de rango.
     */
    private function calcular(RendimientoVehiculo $anterior, int $km): array
    {
        $recorridos = $km - $anterior->kilometraje;

        // Litros de la carga anterior: la línea de la orden que originó la lectura anterior
        $galones = $anterior->detalle_orden_id
            ? DetalleOrden::whereKey($anterior->detalle_orden_id)->value('galones_estimados')
            : null;
        $litros = $galones !== null ? (float) $galones * EstimadorCombustible::LITROS_POR_GALON : null;

        $rendimiento = null;
        if ($litros && $litros > 0 && $recorridos > 0) {
            $calculado = round($recorridos / $litros, 2);
            if ($calculado >= 0.01 && $calculado <= 99.99) {
                $rendimiento = $calculado;
            }
        }

        return [
            'km_recorridos' => $recorridos,
            'litros_base'   => $litros !== null ? round($litros, 2) : null,
            'rendimiento'   => $rendimiento,
        ];
    }
}
