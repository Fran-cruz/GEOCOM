<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ReglasEntrada;
use App\Support\CorreoUsuario;
use App\Models\{Rol, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Login: devuelve el token de Sanctum que la app Kotlin enviará en cada petición
    public function login(Request $request)
    {
        CorreoUsuario::normalizar($request);

        $datos = $request->validate([
            'correo'             => 'required|email|max:254',
            'contrasena'         => 'required|string|max:128',
            'nombre_dispositivo' => 'nullable|string|max:100', // para identificar el token
        ], ReglasEntrada::MENSAJES);

        $coincidencias = User::whereRaw('LOWER(email) = ?', [$datos['correo']])
            ->orderByRaw('CASE WHEN email = ? THEN 0 ELSE 1 END', [$datos['correo']])
            ->limit(2)
            ->get();
        $usuario = $coincidencias->count() === 1
            ? $coincidencias->first()
            : $coincidencias->firstWhere('email', $datos['correo']);

        if (! $usuario) {
            // Ejecuta bcrypt sin depender del algoritmo configurado para las cuentas reales.
            password_verify($datos['contrasena'], '$2y$12$HGCC2eLMVFnYbNlN3Mhzj.PJ6SKV1aMz28kvLDVZhBxDh7vs5arAS');

            return response()->json(['mensaje' => 'Correo o contraseña incorrectos.'], 401);
        }

        if (! Hash::check($datos['contrasena'], $usuario->password)) {
            return response()->json(['mensaje' => 'Correo o contraseña incorrectos.'], 401);
        }

        return DB::transaction(function () use ($usuario, $datos) {
            $actual = User::lockForUpdate()->find($usuario->id);
            if (! $actual || $actual->password !== $usuario->password || $actual->email !== $usuario->email) {
                return response()->json(['mensaje' => 'Correo o contraseña incorrectos.'], 401);
            }

            $rol = $actual->roles()->wherePivot('activo', true)->first();
            if (! $rol || ($rol->nombre === 'conductor' && ! $actual->conductor?->activo)) {
                return response()->json(['mensaje' => 'Tu cuenta está desactivada o no tiene un rol asignado.'], 403);
            }

            $token = $actual->createToken(
                $datos['nombre_dispositivo'] ?? 'app-movil',
                ['mobile'],
                now()->addMinutes(config('sanctum.expiration'))
            );

            $conservar = $actual->tokens()->latest('id')->limit(3)->pluck('id');
            $actual->tokens()->whereNotIn('id', $conservar)->delete();

            return response()->json([
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expira' => true,
                'usuario' => [
                    'id' => $actual->id,
                    'nombre' => $actual->name,
                    'correo' => $actual->email,
                    'rol' => $rol->nombre,
                ],
            ]);
        });
    }

    // Reautenticación para acciones sensibles desde la app móvil.
    // El token identifica al usuario; la contraseña confirma que la acción
    // la está autorizando la persona que tiene el dispositivo desbloqueado.
    public function verificarContrasena(Request $request)
    {
        $datos = $request->validate([
            'contrasena' => 'required|string|max:128',
        ], ReglasEntrada::MENSAJES);

        $usuario = $request->user();
        $rol = $usuario->roles()->wherePivot('activo', true)->first();

        if (! $rol || ($rol->nombre === 'conductor' && ! $usuario->conductor?->activo)) {
            return response()->json([
                'permitido' => false,
                'mensaje' => 'El usuario no tiene un rol activo.',
            ], 403);
        }

        if (! Hash::check($datos['contrasena'], $usuario->password)) {
            return response()->json([
                'permitido' => false,
                'mensaje' => 'Contraseña incorrecta.',
            ], 401);
        }

        return response()->json([
            'permitido' => true,
            'usuario_id' => $usuario->id,
            'rol' => $rol->nombre,
        ]);
    }

    // Logout: elimina solo el token con el que se hizo la petición
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    // Para que la app sepa quién es el usuario y qué rol tiene al reabrirse
    public function yo(Request $request)
    {
        return $this->datosUsuario($request->user());
    }

    public function actualizarPerfil(Request $request)
    {
        CorreoUsuario::normalizar($request);

        $usuario = $request->user();

        $datos = $request->validate([
            'nombre'            => ['sometimes', 'string', 'min:2', 'max:100', 'regex:' . ReglasEntrada::NOMBRE],
            'correo'            => ['bail', 'sometimes', 'email', 'max:254', CorreoUsuario::unico($usuario->id)],
            'telefono'          => ['sometimes', 'string', 'max:20', 'regex:' . ReglasEntrada::TELEFONO],
            'contrasena_actual' => 'sometimes|nullable|string|max:128',
        ], ReglasEntrada::MENSAJES);

        if (array_key_exists('correo', $datos)
            && strcasecmp($datos['correo'], $usuario->email) !== 0
            && ! Hash::check($datos['contrasena_actual'] ?? '', $usuario->password)) {
            throw ValidationException::withMessages([
                'contrasena_actual' => ['La contraseña actual es incorrecta.'],
            ]);
        }

        DB::transaction(function () use ($usuario, $datos) {
            $usuario->update([
                'name'  => $datos['nombre'] ?? $usuario->name,
                'email' => $datos['correo'] ?? $usuario->email,
            ]);

            if ($usuario->conductor && array_key_exists('telefono', $datos)) {
                $usuario->conductor->update(['telefono' => $datos['telefono']]);
            }
        });

        return response()->json($this->datosUsuario($usuario->fresh()));
    }

    public function cambiarMiContrasena(Request $request)
    {
        $datos = $request->validate([
            'contrasena_actual' => 'required|string|max:128',
            'contrasena'        => ['required', 'string', 'max:128', 'different:contrasena_actual', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()],
        ], ReglasEntrada::MENSAJES);

        $usuario = $request->user();

        if (! Hash::check($datos['contrasena_actual'], $usuario->password)) {
            throw ValidationException::withMessages([
                'contrasena_actual' => ['La contraseña actual es incorrecta.'],
            ]);
        }

        DB::transaction(function () use ($usuario, $datos) {
            $actual = User::lockForUpdate()->findOrFail($usuario->id);
            if ($actual->password !== $usuario->password) {
                throw ValidationException::withMessages([
                    'contrasena_actual' => ['La contraseña actual es incorrecta.'],
                ]);
            }

            $actual->update(['password' => $datos['contrasena']]);
            $actual->tokens()->where('id', '!=', $usuario->currentAccessToken()->id)->delete();
        });

        return response()->json(['mensaje' => 'Contraseña actualizada.']);
    }

    private function datosUsuario(User $usuario): array
    {
        $rol = $usuario->roles()->wherePivot('activo', true)->first();

        return [
            'id'       => $usuario->id,
            'nombre'   => $usuario->name,
            'correo'   => $usuario->email,
            'rol'      => $rol?->nombre,
            'telefono' => $usuario->conductor?->telefono,
            'cargo'    => $usuario->conductor?->cargo,
        ];
    }

    // Crea un usuario administrador o de contabilidad.
    public function crearUsuario(Request $request)
    {
        CorreoUsuario::normalizar($request);

        $datos = $request->validate([
            'nombre'     => ['required', 'string', 'min:2', 'max:100', 'regex:' . ReglasEntrada::NOMBRE],
            'correo'     => ['bail', 'required', 'email', 'max:254', CorreoUsuario::unico()],
            'contrasena' => ['required', 'string', 'max:128', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()],
            'rol'        => 'required|in:admin,contabilidad',
        ], ReglasEntrada::MENSAJES);

        $usuario = DB::transaction(function () use ($datos) {
            $usuario = User::create([
                'name'     => $datos['nombre'],
                'email'    => $datos['correo'],
                'password' => $datos['contrasena'],
            ]);

            $usuario->roles()->attach(Rol::where('nombre', $datos['rol'])->value('id'));

            return $usuario;
        });

        return response()->json([
            'id'     => $usuario->id,
            'nombre' => $usuario->name,
            'correo' => $usuario->email,
            'rol'    => $datos['rol'],
        ], 201);
    }

    // Lista usuarios con su rol y el estado de la asignación del rol.
    public function listarUsuarios(Request $request)
    {
        $datos = $request->validate([
            'rol' => 'sometimes|in:admin,contabilidad,conductor',
        ], ReglasEntrada::MENSAJES);

        return User::with('roles')
            ->when($datos['rol'] ?? null, fn ($consulta, $rol) => $consulta->whereHas(
                'roles',
                fn ($roles) => $roles->where('nombre', $rol)
            ))
            ->orderBy('name')
            ->paginate(15)
            ->through(function (User $usuario) {
                $rol = $usuario->roles->first();

                return [
                    'id'     => $usuario->id,
                    'nombre' => $usuario->name,
                    'correo' => $usuario->email,
                    'rol'    => $rol?->nombre,
                    'activo' => (bool) $rol?->pivot->activo,
                ];
            });
    }

    public function cambiarEstado(Request $request, string $id)
    {
        $datos = $request->validate([
            'activo' => 'required|boolean',
            'contrasena_admin' => 'required|string|max:128',
        ], ReglasEntrada::MENSAJES);
        $admin = $request->user();
        $activo = (bool) $datos['activo'];

        if (! Hash::check($datos['contrasena_admin'], $admin->password)) {
            throw ValidationException::withMessages([
                'contrasena_admin' => ['La contraseña del administrador es incorrecta.'],
            ]);
        }

        DB::transaction(function () use ($admin, $id, $activo) {
            // Serializa cambios de estado que podrían desactivar al último administrador.
            $rolAdmin = Rol::where('nombre', 'admin')->lockForUpdate()->firstOrFail();
            abort_unless($admin->tieneRol('admin'), 403);

            $usuario = User::lockForUpdate()->findOrFail($id);
            $rol = $usuario->roles()->whereIn('nombre', ['admin', 'contabilidad'])->firstOrFail();

            if (! $activo) {
                abort_if($usuario->id === $admin->id, 422, 'No puedes desactivar tu propia cuenta.');
                if ($rol->id === $rolAdmin->id && $rol->pivot->activo) {
                    $activos = DB::table('rol_usuario')->where('rol_id', $rolAdmin->id)->where('activo', true)->count();
                    abort_if($activos <= 1, 422, 'Debe quedar al menos un administrador activo.');
                }
                $usuario->tokens()->delete();
            }

            $usuario->roles()->updateExistingPivot($rol->id, ['activo' => $activo]);
        });

        return response()->json(['id' => (int) $id, 'activo' => $activo]);
    }

    // Cambia la contraseña de un usuario, excepto la de otro administrador.
    public function cambiarContrasena(Request $request, string $id)
    {
        $datos = $request->validate([
            'contrasena' => ['required', 'string', 'max:128', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()],
        ], ReglasEntrada::MENSAJES);

        $usuario = User::findOrFail($id);
        $usuarioActual = $request->user();

        abort_if($usuario->id === $usuarioActual->id, 422, 'Usa Mi perfil para cambiar tu contraseña.');
        $request->validate(['contrasena_admin' => 'required|string|max:128']);

        if (! Hash::check($request->input('contrasena_admin'), $usuarioActual->password)) {
            throw ValidationException::withMessages([
                'contrasena_admin' => ['La contraseña del administrador es incorrecta.'],
            ]);
        }

        if ($usuario->roles()->where('nombre', 'admin')->exists()
            && $usuario->id !== $usuarioActual->id) {
            return response()->json([
                'mensaje' => 'No puedes cambiar la contraseña de otro administrador.',
            ], 403);
        }

        DB::transaction(function () use ($usuario, $datos) {
            $usuario->update(['password' => $datos['contrasena']]);
            $usuario->tokens()->delete();
        });

        return response()->json(['mensaje' => 'Contraseña actualizada.']);
    }
}
