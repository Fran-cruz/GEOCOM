<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScraperImagen extends Model
{
    protected $table = 'scraper_imagenes';
    protected $primaryKey = 'sha256';
    public $incrementing = false;
    protected $keyType = 'string';
    public const CREATED_AT = 'procesada_en';
    public const UPDATED_AT = null;
    protected $guarded = [];

    protected $casts = [
        'vigente_desde' => 'date',
        'procesada_en' => 'datetime',
    ];
}
