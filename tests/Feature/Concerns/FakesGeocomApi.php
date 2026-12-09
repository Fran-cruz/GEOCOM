<?php

namespace Tests\Feature\Concerns;

use App\Auth\GeocomUser;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

trait FakesGeocomApi
{
    protected function fakeGeocomApi(?callable $override = null): void
    {
        Http::fake(function (Request $request) use ($override) {
            $path = trim((string) parse_url($request->url(), PHP_URL_PATH), '/');
            while (str_starts_with($path, 'api/')) {
                $path = substr($path, 4);
            }
            if ($override) {
                $response = $override($request, $path);
                if ($response !== null) {
                    return $response;
                }
            }

            if ($path === 'login') {
                return Http::response([
                    'token' => 'fake-sanctum-token',
                    'usuario' => [
                        'id' => 42,
                        'nombre' => 'Portal Admin',
                        'correo' => 'admin@example.test',
                        'rol' => 'admin',
                    ],
                ]);
            }
            if ($path === 'me') {
                return Http::response([
                    'id' => 42,
                    'name' => 'Portal Admin',
                    'email' => 'admin@example.test',
                    'roles' => [['nombre' => 'admin', 'activo' => true]],
                ]);
            }
            if ($path === 'yo') {
                return Http::response([
                    'id' => 42,
                    'nombre' => 'Portal Admin',
                    'correo' => 'admin@example.test',
                    'rol' => 'admin',
                ]);
            }
            if ($path === 'combustibles') {
                return Http::response([[
                    'id' => 1,
                    'ciudad' => 'tegucigalpa',
                    'combustible' => 'diesel',
                    'precio' => 100,
                    'vigente_desde' => '2026-12-01',
                ]]);
            }
            if ($path === 'combustibles/historial') {
                return Http::response([
                    'ciudad' => 'tegucigalpa',
                    'semanas' => [['vigente_desde' => '2026-12-01', 'diesel' => 100]],
                ]);
            }
            if ($path === 'reportes/resumen') {
                return Http::response([
                    'resumen' => [
                        'total' => 0,
                        'por_estado' => [],
                        'ordenes_ejecutadas' => 0,
                        'monto_total' => 0,
                    ],
                    'por_combustible' => [],
                    'por_mes' => [],
                    'por_vehiculo' => [],
                    'top_conductores' => [],
                    'top_gasolineras' => [],
                ]);
            }
            if (in_array($path, ['reportes/por-conductor', 'reportes/por-gasolinera'], true)) {
                return Http::response([]);
            }
            if (in_array($path, ['ordenes', 'solicitudes', 'conductores', 'vehiculos', 'gasolineras'], true)) {
                return Http::response([
                    'data' => [],
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 15,
                    'total' => 0,
                ]);
            }
            if ($path === 'logout') {
                return Http::response([], 204);
            }

            return Http::response(['message' => 'Endpoint unavailable'], 404);
        });
    }

    protected function signInToPortal(string $role = 'admin'): void
    {
        $roleData = ['nombre' => $role, 'activo' => true];
        $user = [
            'id' => 42,
            'name' => 'Portal User',
            'email' => 'user@example.test',
            'password' => null,
            'remember_token' => null,
            'roles' => [$roleData],
            'rol' => $role,
        ];

        $this->withSession([
            'geocom_api_token' => 'fake-sanctum-token',
            'geocom_api_user' => $user,
        ]);
        $this->actingAs(new GeocomUser($user), 'web');
    }
}
