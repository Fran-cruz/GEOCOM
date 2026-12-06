<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Auditoria extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'auditorias';
    protected $fillable = ['user_id', 'accion', 'objeto_tipo', 'objeto_id', 'datos', 'ip'];
    protected $casts = ['datos' => 'array'];

    public function usuario() { return $this->belongsTo(User::class, 'user_id'); }

    /**
     * Deja constancia de una acción del usuario autenticado.
     * $datos guarda lo útil para revisar después, por ejemplo ['antes' => [...], 'despues' => [...]].
     * Nunca debe romper la petición: si el registro falla, solo se reporta en el log.
     */
    public static function registrar(string $accion, ?Model $objeto = null, array $datos = []): void
    {
        try {
            static::create([
                'user_id'     => request()->user()?->id,
                'accion'      => $accion,
                'objeto_tipo' => $objeto ? strtolower(class_basename($objeto)) : 'sistema',
                'objeto_id'   => $objeto?->getKey(),
                'datos'       => $datos ?: null,
                'ip'          => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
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
