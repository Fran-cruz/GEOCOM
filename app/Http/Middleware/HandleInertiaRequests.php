<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $usuario = $request->user();
        $roles = $usuario?->getAttribute('roles') ?? [];
        if ($roles instanceof \Illuminate\Support\Collection) {
            $roles = $roles->map(fn ($role) => ['nombre' => $role->nombre])->all();
        } else {
            $roles = is_array($roles) ? $roles : [$roles];
        }
        if ($usuario && $roles === [] && method_exists($usuario, 'roles')) {
            $roles = $usuario->roles()->wherePivot('activo', true)->get()
                ->map(fn ($role) => ['nombre' => $role->nombre])
                ->all();
        }
        $roleNames = array_values(array_filter(array_map(
            fn ($role) => is_array($role) ? ($role['nombre'] ?? $role['name'] ?? null) : $role,
            $roles
        )));
        $role = $roleNames[0] ?? $usuario?->getAttribute('rol');
        $hasRole = fn (string $name) => $usuario
            ? (method_exists($usuario, 'hasRole') ? $usuario->hasRole($name) : $usuario->tieneRol($name))
            : false;
        $canOperate = $hasRole('admin');
        $canConsult = $usuario
            ? ($hasRole('admin') || $hasRole('supervisor') || $hasRole('contabilidad'))
            : false;
        $serverUrl = rtrim((string) config('services.geocom.server_url'), '/');

        return [
            ...parent::share($request),
            'server_url' => $serverUrl,
            'auth' => [
                'user' => $usuario
                    ? [
                        'id' => $usuario->id,
                        'name' => $usuario->name,
                        'email' => $usuario->email,
                        'telefono' => $usuario->getAttribute('telefono'),
                        'rol' => $role,
                        'roles' => $roleNames,
                    ]
                    : null,
                'can_operate' => $canOperate,
                'can_consult' => $canConsult,
                'server_url' => $serverUrl,
            ],
            'can_operate' => $canOperate,
            'can_consult' => $canConsult,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
