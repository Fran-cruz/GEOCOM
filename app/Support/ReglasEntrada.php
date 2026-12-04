<?php

namespace App\Support;

class ReglasEntrada
{
    public const NOMBRE = "/^\\p{L}[\\p{L} .'-]*$/uD";
    public const TELEFONO = '/^[0-9 ()+\-]{8,20}$/D';
    public const PLACA = '/^[A-Za-z0-9 -]+$/D';
    public const MARCA_MODELO = '/^[\p{L}0-9][\p{L}0-9 .\-\/+]*$/uD';
    public const GASOLINERA = "/^[\\p{L}0-9 .,\\-&'#()]+$/uD";
    public const DIRECCION = '/^[\p{L}0-9 .,\-#\/()]+$/uD';
}
