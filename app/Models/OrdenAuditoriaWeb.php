<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenAuditoriaWeb extends Model
{
    protected $table = 'orden_auditorias_web';

    protected $fillable = [
        'orden_id',
        'numero_orden',
        'usuario_id',
        'usuario_nombre',
        'cambios',
        'datos_nuevos',
    ];

    protected $casts = [
        'cambios' => 'array',
        'datos_nuevos' => 'array',
    ];
}
