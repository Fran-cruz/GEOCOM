<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConciliacionContable extends Model
{
    protected $table = 'conciliaciones_contables';

    protected $fillable = [
        'detalle_orden_id',
        'monto_real',
        'motivo_diferencia',
        'estado',
        'registrado_por',
        'cerrado_por',
        'cerrada_en',
        'reabierto_por',
        'motivo_reapertura',
        'reabierta_en',
    ];

    protected $casts = [
        'monto_real' => 'decimal:2',
        'cerrada_en' => 'datetime',
        'reabierta_en' => 'datetime',
    ];

    public function detalle()
    {
        return $this->belongsTo(DetalleOrden::class, 'detalle_orden_id');
    }

    public function registrador()
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function cerrador()
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    public function reaperturador()
    {
        return $this->belongsTo(User::class, 'reabierto_por');
    }
}
