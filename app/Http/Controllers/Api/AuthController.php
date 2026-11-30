<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Rol, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    // Login: devuelve el token de Sanctum que la app Kotlin enviará en cada petición
    public function login(Request $request)
    {
        $datos = $request->validate([
            'correo'             => 'required|email',
            'contrasena'         => 'required|string',
            'nombre_dispositivo' => 'nullable|string|max:100', // para identificar el token
        ]);

        $usuario = User::where('email', $datos['correo'])->first();

        // Mismo mensaje para correo o contraseña mal, para no revelar qué falló
        if (! $usuario || ! Hash::check($datos['contrasena'], $usuario->password)) {
            return response()->json(['mensaje' => 'Correo o contraseña incorrectos.'], 401);
        }

        // Debe tener un rol activo; si es conductor, su ficha también debe estar activa
        $rol = $usuario->roles()->wherePivot('activo', true)->first();
        if (! $rol || ($rol->nombre === 'conductor' && ! $usuario->conductor?->activo)) {
            return response()->json(['mensaje' => 'Tu cuenta está desactivada o no tiene un rol asignado.'], 403);
        }

        // Los tokens móviles no caducan. Se revocan únicamente al cerrar sesión
        // (o si se eliminan manualmente desde personal_access_tokens).
        $token = $usuario->createToken(
            $datos['nombre_dispositivo'] ?? 'app-movil',
            ['mobile'],
            null
        )->plainTextToken;

        return response()->json([
            'token'   => $token,
            'token_type' => 'Bearer',
            'expira' => false,
            'usuario' => [
                'id'     => $usuario->id,
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'rol'    => $rol->nombre, // admin, contabilidad o conductor
            ],
        ]);
    }

    // Reautenticación para acciones sensibles desde la app móvil.
    // El token identifica al usuario; la contraseña confirma que la acción
    // la está autorizando la persona que tiene el dispositivo desbloqueado.
    public function verificarContrasena(Request $request)
    {
        $datos = $request->validate([
            'contrasena' => 'required|string',
        ]);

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
        $usuario = $request->user();
        $rol = $usuario->roles()->wherePivot('activo', true)->first();

        return [
            'id'     => $usuario->id,
            'nombre' => $usuario->name,
            'correo' => $usuario->email,
            'rol'    => $rol?->nombre,
        ];
    }

    // Crea un usuario administrador o de contabilidad.
    public function crearUsuario(Request $request)
    {
        $datos = $request->validate([
            'nombre'     => 'required|string|max:255',
            'correo'     => 'required|email|unique:users,email',
            'contrasena' => 'required|string|min:8',
            'rol'        => 'required|in:admin,contabilidad',
        ]);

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
        ]);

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

    // Cambia la contraseña de un usuario, excepto la de otro administrador.
    public function cambiarContrasena(Request $request, string $id)
    {
        $datos = $request->validate([
            'contrasena' => 'required|string|min:8',
        ]);

        $usuario = User::findOrFail($id);
        $usuarioActual = $request->user();

        if ($usuario->roles()->where('nombre', 'admin')->exists()
            && $usuario->id !== $usuarioActual->id) {
            return response()->json([
                'mensaje' => 'No puedes cambiar la contraseña de otro administrador.',
            ], 403);
        }

        $usuario->update(['password' => $datos['contrasena']]);

        if ($usuario->id === $usuarioActual->id) {
            $tokenActual = $usuarioActual->currentAccessToken();
            $usuario->tokens()->where('id', '!=', $tokenActual->id)->delete();
        } else {
            $usuario->tokens()->delete();
        }

        return response()->json(['mensaje' => 'Contraseña actualizada.']);
    }
}
