<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RendimientoVehiculo extends Model
{
    protected $table = 'rendimientos_vehiculo';
    protected $fillable = [
        'vehiculo_id', 'detalle_orden_id', 'kilometraje', 'km_recorridos', 'litros_base',
        'rendimiento_km_litro', 'origen', 'valido', 'fecha_lectura', 'corregido_por', 'nota',
    ];
    protected $casts = [
        'valido'               => 'boolean',
        'fecha_lectura'        => 'datetime',
        'litros_base'          => 'decimal:2',
        'rendimiento_km_litro' => 'decimal:2',
    ];

    public function vehiculo()     { return $this->belongsTo(Vehiculo::class, 'vehiculo_id'); }
    public function detalleOrden() { return $this->belongsTo(DetalleOrden::class, 'detalle_orden_id'); }
    public function corregidoPor() { return $this->belongsTo(User::class, 'corregido_por'); }
}
