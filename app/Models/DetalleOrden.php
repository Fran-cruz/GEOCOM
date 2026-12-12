<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetalleOrden extends Model
{
    protected $table = 'detalle_ordenes';
    protected $fillable = [
        'orden_id', 'tipo_destino', 'vehiculo_id', 'descripcion_mgp',
        'tipo_combustible', 'monto', 'ruta_evidencia', 'fecha_evidencia',
        'combustible_precio', 'ciudad_precio', 'precio_galon', 'precio_vigente_desde',
        'galones_estimados', 'km_estimados',
    ];
    protected $casts = [
        'monto'                => 'decimal:2',
        'fecha_evidencia'      => 'datetime',
        'precio_galon'         => 'decimal:2',
        'precio_vigente_desde' => 'date:Y-m-d',
        'galones_estimados'    => 'decimal:2',
        'km_estimados'         => 'decimal:2',
    ];

    // Campos legacy (una sola foto por línea); ya no se usan, se ocultan al cliente
    protected $hidden = ['ruta_evidencia'];

    // Las 4 fotos de esta línea (bomba, tablero, tanque, factura)
    public function evidencias()
    {
        return $this->hasMany(Evidencia::class, 'detalle_orden_id')->orderBy('id');
    }

    public function conciliacion()
    {
        return $this->hasOne(ConciliacionContable::class, 'detalle_orden_id');
    }

    public function rendimiento() { return $this->hasOne(RendimientoVehiculo::class, 'detalle_orden_id'); }

    public function orden()    { return $this->belongsTo(Orden::class, 'orden_id'); }
    public function vehiculo() { return $this->belongsTo(Vehiculo::class, 'vehiculo_id'); }
}
