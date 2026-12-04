<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class FechaHonduras
{
    public const ZONA = 'America/Tegucigalpa';

    public static function inicioUtc(string $fecha): Carbon
    {
        return Carbon::parse($fecha, self::ZONA)->startOfDay()->utc();
    }

    public static function siguienteDiaUtc(string $fecha): Carbon
    {
        return Carbon::parse($fecha, self::ZONA)->addDay()->startOfDay()->utc();
    }
}
