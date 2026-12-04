<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gasolinera extends Model
{
    protected $table = 'gasolineras';
    // es_foranea no se recibe del API: se marca solo en la base (migración o seeder)
    protected $fillable = ['nombre', 'direccion', 'codigo_qr', 'requiere_qr', 'activo'];

    protected $casts = ['requiere_qr' => 'boolean', 'es_foranea' => 'boolean', 'activo' => 'boolean'];

    public function ordenes() { return $this->hasMany(Orden::class, 'gasolinera_id'); }
}
