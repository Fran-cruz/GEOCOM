<?php

namespace App\Http\Controllers\Web;

use App\Auth\GeocomUser;
use App\Http\Controllers\Controller;
use App\Services\GeocomApiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthWebController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request, GeocomApiClient $api)
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        try {
            $response = $api->login([
                'email' => $datos['email'],
                'password' => $datos['password'],
                'correo' => $datos['email'],
                'contrasena' => $datos['password'],
                'nombre_dispositivo' => 'portal-web',
            ]);
        } catch (ConnectionException $exception) {
            report($exception);

            return back()->withErrors(['email' => 'No se pudo conectar con GEOCOM. Verifica tu conexión e inténtalo de nuevo.'])
                ->onlyInput('email');
        } catch (RequestException $exception) {
            report($exception);

            return back()->withErrors(['api' => 'GEOCOM no pudo completar el inicio de sesión. Inténtalo de nuevo más tarde.'])
                ->onlyInput('email');
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $key = match ($field) {
                    'correo' => 'email',
                    'contrasena' => 'password',
                    default => $field,
                };
                $errors[$key] = $messages;
            }

            return back()->withErrors($errors)->onlyInput('email');
        }

        if ($response->unauthorized()) {
            return back()->withErrors(['email' => $response->json('mensaje', 'El correo o la contraseña no son correctos.')])
                ->onlyInput('email');
        }

        if ($response->forbidden()) {
            return back()->withErrors(['email' => $response->json('mensaje', 'La cuenta está inactiva o no tiene un rol habilitado.')])
                ->onlyInput('email');
        }

        $payload = $response->json();
        $user = $payload['user'] ?? $payload['usuario'] ?? $payload['data']['user'] ?? $payload['data']['usuario'] ?? null;
        $token = $payload['token'] ?? $payload['access_token'] ?? $payload['data']['token'] ?? null;
        if (! is_array($user) || ! $token) {
            return back()->withErrors(['email' => 'GEOCOM respondió sin los datos de sesión esperados.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put('geocom_api_token', $token);
        try {
            try {
                $profile = $api->get('/me')->json();
            } catch (RequestException $exception) {
                if (! in_array($exception->response->status(), [404, 405], true)) {
                    throw $exception;
                }
                try {
                    $profile = $api->get('/yo')->json();
                } catch (RequestException $fallbackException) {
                    if (! in_array($fallbackException->response->status(), [404, 405], true)) {
                        throw $fallbackException;
                    }
                    $profile = null;
                }
            }
        } catch (ConnectionException|RequestException|AuthenticationException $exception) {
            report($exception);
            $request->session()->forget('geocom_api_token');

            return back()->withErrors(['api' => 'No se pudo verificar tu perfil en GEOCOM. Inténtalo de nuevo.'])
                ->onlyInput('email');
        }
        if (is_array($profile)) {
            $profileUser = $profile['user'] ?? $profile['usuario'] ?? $profile['data']['user']
                ?? $profile['data']['usuario'] ?? $profile;
            if (is_array($profileUser) && ! empty($profileUser['id'])) {
                $user = $profileUser;
            }
        }

        $user = $this->normalizeUser($user);
        $allowedRoles = ['admin', 'supervisor', 'contabilidad'];
        if (! $user['id'] || ! array_intersect($allowedRoles, array_column($user['roles'], 'nombre'))) {
            $request->session()->forget('geocom_api_token');

            return back()->withErrors(['email' => 'No tienes un rol activo autorizado para el portal web.'])->onlyInput('email');
        }

        $request->session()->put([
            'geocom_api_user' => $user,
        ]);
        Auth::login(new GeocomUser($user));

        return redirect('/dashboard')->with('success', 'Bienvenido a GEOCOM, '.$user['name'].'.');
    }

    public function logout(Request $request, GeocomApiClient $api)
    {
        $logoutConfirmed = true;
        try {
            $api->post('/logout');
        } catch (ConnectionException $exception) {
            report($exception);
            $logoutConfirmed = false;
        } catch (\Illuminate\Http\Client\RequestException $exception) {
            report($exception);
            $logoutConfirmed = false;
        } catch (AuthenticationException $exception) {
            report($exception);
            $logoutConfirmed = false;
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $logoutConfirmed
            ? redirect('/login')->with('success', 'Tu sesión se cerró correctamente.')
            : redirect('/login')->with('error', 'Tu sesión local se cerró, pero GEOCOM no confirmó el cierre remoto.');
    }

    private function normalizeUser(array $user): array
    {
        $roles = $user['roles'] ?? [];
        if ($roles === []) {
            $roles = $user['rol'] ?? $user['role'] ?? [];
        }
        $roles = is_array($roles) ? $roles : [$roles];
        $roles = array_values(array_filter(array_map(function ($role) {
            if (is_string($role)) {
                return ['nombre' => $role];
            }
            if (! is_array($role) || ($role['activo'] ?? true) === false) {
                return null;
            }

            $name = $role['nombre'] ?? $role['name'] ?? $role['slug'] ?? null;

            return $name ? ['nombre' => $name] : null;
        }, $roles)));

        return [
            ...$user,
            'id' => $user['id'] ?? $user['usuario_id'] ?? null,
            'name' => $user['name'] ?? $user['nombre'] ?? '',
            'email' => $user['email'] ?? $user['correo'] ?? '',
            'password' => $user['password'] ?? null,
            'remember_token' => null,
            'roles' => $roles,
            'rol' => $user['rol'] ?? $user['role'] ?? ($roles[0]['nombre'] ?? null),
        ];
    }
}
