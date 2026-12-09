<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Auditoria extends Model
{
    protected $table = 'auditorias';
    protected $fillable = ['usuario_id', 'accion', 'entidad', 'entidad_id', 'datos_anteriores', 'datos_nuevos', 'motivo', 'ip'];
    protected $casts = ['datos_anteriores' => 'array', 'datos_nuevos' => 'array'];

    public function usuario() { return $this->belongsTo(User::class, 'usuario_id'); }

    /**
     * Deja constancia de una acción del usuario autenticado.
     * $datos guarda lo útil para revisar después, por ejemplo ['antes' => [...], 'despues' => [...]].
     * Nunca debe romper la petición: si el registro falla, solo se reporta en el log.
     */
    public static function registrar(...$argumentos): self
    {
        if (($argumentos[0] ?? null) instanceof Request) {
            [$request, $accion, $entidad, $entidadId, $anteriores, $nuevos, $motivo] = array_pad($argumentos, 7, null);
        } else {
            [$accion, $objeto, $datos] = array_pad($argumentos, 3, null);
            $request = request();
            $entidad = $objeto instanceof Model ? strtolower(class_basename($objeto)) : 'sistema';
            $entidadId = $objeto instanceof Model ? $objeto->getKey() : null;
            $anteriores = is_array($datos) ? ($datos['antes'] ?? null) : null;
            $nuevos = is_array($datos) ? ($datos['despues'] ?? $datos) : null;
            $motivo = null;
        }

        return static::create([
            'usuario_id' => $request->user()?->getAuthIdentifier(),
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'datos_anteriores' => $anteriores,
            'datos_nuevos' => $nuevos,
            'motivo' => $motivo,
            'ip' => $request->ip(),
        ]);
    }

    /**
     * Compara un modelo antes y después de guardarlo y devuelve solo lo que cambió:
     * ['campo' => ['antes' => x, 'despues' => y]]. Vacío si no hubo cambios.
     */
    public static function diferencias(array $antes, array $despues): array
    {
        $cambios = [];

        foreach ($despues as $campo => $nuevo) {
            $anterior = $antes[$campo] ?? null;

            if ($anterior != $nuevo) { // != a propósito: "500.00" y 500 son el mismo monto
                $cambios[$campo] = ['antes' => $anterior, 'despues' => $nuevo];
            }
        }

        return $cambios;
    }
}
