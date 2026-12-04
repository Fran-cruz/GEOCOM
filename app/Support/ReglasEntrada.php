<?php

namespace App\Support;

class ReglasEntrada
{
    public const MENSAJES = [
        'nombre.regex' => 'El nombre contiene caracteres no permitidos.',
        'telefono.regex' => 'El teléfono debe tener entre 8 y 20 caracteres válidos.',
        'placa.regex' => 'La placa solo puede contener letras, números, espacios y guiones.',
        'marca.regex' => 'La marca contiene caracteres no permitidos.',
        'modelo.regex' => 'El modelo contiene caracteres no permitidos.',
        'direccion.regex' => 'La dirección contiene caracteres no permitidos.',
        'cargo.in' => 'Selecciona un cargo válido.',
        'correo.max' => 'El correo no puede superar 254 caracteres.',
        'contrasena.max' => 'La contraseña no puede superar 128 caracteres.',
        'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
        'contrasena.letters' => 'La contraseña debe incluir al menos una letra.',
        'contrasena.numbers' => 'La contraseña debe incluir al menos un número.',
        'contrasena_actual.max' => 'La contraseña actual no puede superar 128 caracteres.',
        'descripcion_actividad.min' => 'La descripción de la actividad debe tener al menos 5 caracteres.',
        'descripcion_mgp.min' => 'La descripción MGP debe tener al menos 3 caracteres.',
    ];

    public const NOMBRE = "/^\\p{L}[\\p{L} .'-]*$/uD";
    public const TELEFONO = '/^[0-9 ()+\-]{8,20}$/D';
    public const PLACA = '/^[A-Za-z0-9 -]+$/D';
    public const MARCA_MODELO = '/^[\p{L}0-9][\p{L}0-9 .\-\/+]*$/uD';
    public const GASOLINERA = "/^[\\p{L}0-9 .,\\-&'#()]+$/uD";
    public const DIRECCION = '/^[\p{L}0-9 .,\-#\/()]+$/uD';
}
