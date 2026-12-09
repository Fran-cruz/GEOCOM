<?php

namespace App\Providers;

use App\Auth\GeocomUserProvider;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('geocom', fn () => new GeocomUserProvider());

        // Cada Gate recibe el usuario autenticado y devuelve true (pasa) o false (403)
        $respuestaLimite = fn (Request $request, array $headers) =>
            response()->json(['mensaje' => 'Demasiados intentos. Intenta de nuevo más tarde.'], 429, $headers);

        RateLimiter::for('login', function (Request $request) use ($respuestaLimite) {
            $correo = $request->input('correo');

            return Limit::perMinute(5)
                ->by(Str::lower(trim(is_string($correo) ? $correo : '')) . '|' . $request->ip())
                ->response($respuestaLimite);
        });

        RateLimiter::for('verificar-contrasena', fn (Request $request) =>
            Limit::perMinute(6)->by($request->user()->id)->response($respuestaLimite)
        );

        Gate::define('admin',        fn (User $usuario) => $usuario->tieneRol('admin'));
        Gate::define('conductor', fn (User $usuario) => $usuario->tieneRol('conductor') && (bool) $usuario->conductor?->activo);
        Gate::define('usuario-activo', fn (User $usuario) =>
            $usuario->tieneRol('admin') || $usuario->tieneRol('contabilidad') || $usuario->can('conductor')
        );
        Gate::define('contabilidad', fn (User $usuario) => $usuario->tieneRol('contabilidad'));
        // 'consulta' = solo lectura: admin o contabilidad
        Gate::define('consulta',     fn (User $usuario) => $usuario->tieneRol('admin') || $usuario->tieneRol('contabilidad'));
        Gate::define('web_consulta', fn (User $usuario) =>
            $usuario->tieneRol('admin')
            || $usuario->tieneRol('supervisor')
            || $usuario->tieneRol('contabilidad')
        );
        Gate::define('web_operativo', fn (User $usuario) => $usuario->tieneRol('admin'));

        // Escaneo de QR: 10 intentos por minuto por usuario
        RateLimiter::for('escaneo-qr', fn (Request $request) => Limit::perMinute(10)
            ->by('escaneo-qr:' . $request->user()?->id)
            ->response(fn () => response()->json([
                'mensaje' => 'Demasiados intentos de escaneo. Espera un minuto e intenta de nuevo.',
            ], 429)));
    }
}
