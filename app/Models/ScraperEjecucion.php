<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScraperEjecucion extends Model
{
    protected $table = 'scraper_ejecuciones';
    public const CREATED_AT = 'ejecutado_en';
    public const UPDATED_AT = null;
    protected $guarded = [];

    protected $casts = [
        'ejecutado_en' => 'datetime',
        'vigente_desde' => 'date',
    ];
}
