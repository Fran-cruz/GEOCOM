<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CorreoUsuario
{
    public static function normalizar(Request $request): void
    {
        $correo = $request->input('correo');

        if (is_string($correo)) {
            $request->merge(['correo' => Str::lower(trim($correo))]);
        }
    }

    public static function unico(?int $ignorar = null): Closure
    {
        return function (string $atributo, string $correo, Closure $fallar) use ($ignorar): void {
            if (User::whereRaw('LOWER(email) = ?', [$correo])->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))->exists()) {
                $fallar('El correo ya está registrado.');
            }
        };
    }
}
