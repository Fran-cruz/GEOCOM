<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Auditoria extends Model
{
    protected $table = 'auditorias';

    protected $fillable = [
        'usuario_id',
        'accion',
        'entidad',
        'entidad_id',
        'datos_anteriores',
        'datos_nuevos',
        'motivo',
        'ip',
    ];

    protected $casts = [
        'datos_anteriores' => 'array',
        'datos_nuevos' => 'array',
    ];

    public static function registrar(
        Request $request,
        string $accion,
        string $entidad,
        ?int $entidadId = null,
        ?array $anteriores = null,
        ?array $nuevos = null,
        ?string $motivo = null
    ): self {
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

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
