<?php

namespace App\Providers;

use App\Auth\GeocomUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        $hasRole = fn ($user, string $role) => method_exists($user, 'hasRole')
            ? $user->hasRole($role)
            : $user->tieneRol($role);
        Gate::define('admin', fn ($user) => $hasRole($user, 'admin'));
        Gate::define('conductor', fn ($user) => $hasRole($user, 'conductor'));
        Gate::define('contabilidad', fn ($user) => $hasRole($user, 'contabilidad'));
        Gate::define('supervisor', fn ($user) => $hasRole($user, 'supervisor'));
        Gate::define('consulta', fn ($user) => $hasRole($user, 'admin') || $hasRole($user, 'supervisor') || $hasRole($user, 'contabilidad'));
        Gate::define('web_operativo', fn ($user) => $hasRole($user, 'admin'));
        Gate::define('web_consulta', fn ($user) => $hasRole($user, 'admin') || $hasRole($user, 'supervisor') || $hasRole($user, 'contabilidad'));
    }
}