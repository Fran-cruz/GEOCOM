<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ReglasEntrada;
use App\Support\CorreoUsuario;
use App\Models\{Conductor, Rol, User};
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ConductorController extends Controller
{
    // Lista paginada; with() carga el usuario en la misma consulta (evita N+1)
    public function index()
    {
        return Conductor::with('usuario:id,name,email')->latest()->paginate(15);
    }

    // Crea el usuario, le asigna el rol conductor y crea su ficha, todo en una transacción:
    // si algo falla, no queda nada a medias
    public function store(Request $request)
    {
        CorreoUsuario::normalizar($request);

        $datos = $request->validate([
            'nombre'     => ['required', 'string', 'min:2', 'max:100', 'regex:' . ReglasEntrada::NOMBRE],
            'correo'     => ['bail', 'required', 'email', 'max:254', CorreoUsuario::unico()],
            'contrasena' => ['required', 'string', 'max:128', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()],
            'telefono'   => ['required', 'string', 'max:20', 'regex:' . ReglasEntrada::TELEFONO],
            'cargo'      => 'required|in:tecnico,tecnico_jefe_cuadrilla',
        ], ReglasEntrada::MENSAJES);

        $conductor = DB::transaction(function () use ($datos) {
            // El password se cifra solo gracias al cast "hashed" del User
            $usuario = User::create([
                'name'     => $datos['nombre'],
                'email'    => $datos['correo'],
                'password' => $datos['contrasena'],
            ]);

            $usuario->roles()->attach(Rol::where('nombre', 'conductor')->value('id'));

            return Conductor::create([
                'usuario_id' => $usuario->id,
                'telefono'   => $datos['telefono'],
                'cargo'      => $datos['cargo'],
            ]);
        });

        return response()->json($conductor->load('usuario:id,name,email'), 201);
    }

    public function show(string $id)
    {
        return Conductor::with('usuario:id,name,email')->findOrFail($id);
    }

    // Actualiza datos del usuario (nombre, correo) y de la ficha (teléfono, cargo, activo)
    public function update(Request $request, string $id)
    {
        CorreoUsuario::normalizar($request);

        $conductor = Conductor::findOrFail($id);

        $datos = $request->validate([
            'nombre'   => ['sometimes', 'string', 'min:2', 'max:100', 'regex:' . ReglasEntrada::NOMBRE],
            // ignore(): permite conservar su propio correo sin error de "ya existe"
            'correo'   => ['bail', 'sometimes', 'email', 'max:254', CorreoUsuario::unico($conductor->usuario_id)],
            'telefono' => ['sometimes', 'string', 'max:20', 'regex:' . ReglasEntrada::TELEFONO],
            'cargo'    => ['sometimes', Rule::in(['tecnico', 'tecnico_jefe_cuadrilla', $conductor->cargo])],
            'activo'   => 'sometimes|boolean',
            'contrasena' => ['sometimes', 'nullable', 'string', 'max:128', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()],
        ], ReglasEntrada::MENSAJES);

        DB::transaction(function () use ($conductor, $datos) {
            $usuario = User::lockForUpdate()->findOrFail($conductor->usuario_id);

            if (filled($datos['contrasena'] ?? null)) {
                $usuario->update(['password' => $datos['contrasena']]);
                $usuario->tokens()->delete();
            }

            // array_filter descarta los null, así solo se actualiza lo que se envió
            $usuario->update(array_filter([
                'name'  => $datos['nombre'] ?? null,
                'email' => $datos['correo'] ?? null,
            ]));
            $conductor->update(Arr::only($datos, ['telefono', 'cargo', 'activo']));

            if (array_key_exists('activo', $datos) && ! $conductor->activo) {
                $usuario->tokens()->delete();
            }
        });

        return $conductor->fresh('usuario');
    }

    // No se borra: se desactiva para conservar el historial de órdenes
    public function destroy(string $id)
    {
        DB::transaction(function () use ($id) {
            $conductor = Conductor::findOrFail($id);
            $usuario = User::lockForUpdate()->findOrFail($conductor->usuario_id);
            $conductor->update(['activo' => false]);
            $usuario->tokens()->delete();
        });

        return response()->noContent();
    }
}
