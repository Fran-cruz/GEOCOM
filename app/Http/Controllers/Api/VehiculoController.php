<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ReglasEntrada;
use App\Models\Auditoria;
use App\Models\Vehiculo;
use App\Services\RendimientoVehiculoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;

class VehiculoController extends Controller
{
    // Por defecto solo vehículos activos, ordenados por placa.
    // Admin y contabilidad pueden pedir ?estado=inactivos o ?estado=todos
    // para ver los desactivados (y reactivarlos). El conductor siempre ve solo activos.
    public function index(Request $request)
    {
        $consulta = Vehiculo::orderBy('placa');
        $estado = $request->user()->can('consulta') ? $request->query('estado') : null;

        match ($estado) {
            'todos'     => null,
            'inactivos' => $consulta->where('activo', false),
            default     => $consulta->where('activo', true),
        };

        return $consulta->paginate(30);
    }

    public function store(Request $request)
    {
        if (is_string($request->input('placa'))) {
            $request->merge(['placa' => strtoupper($request->input('placa'))]);
        }

        $datos = $request->validate([
            'placa'            => ['required', 'string', 'min:4', 'max:15', 'regex:' . ReglasEntrada::PLACA, 'unique:vehiculos,placa'],
            'marca'            => ['required', 'string', 'max:50', 'regex:' . ReglasEntrada::MARCA_MODELO],
            'modelo'           => ['required', 'string', 'max:80', 'regex:' . ReglasEntrada::MARCA_MODELO],
            'anio'             => 'nullable|integer|between:1980,' . (now()->year + 1),
            'tipo_combustible' => 'sometimes|in:diesel,gasolina',
            // Opcional: si no viene, la base usa 8.00 km/litro
            'rendimiento_km_litro' => 'sometimes|numeric|between:0.01,99.99',
            // Odómetro actual: es la base para calcular el rendimiento con las próximas órdenes
            'kilometraje_inicial' => 'nullable|integer|min:0|max:9999999',
        ], ReglasEntrada::MENSAJES);

        $kilometraje = $datos['kilometraje_inicial'] ?? null;
        unset($datos['kilometraje_inicial']);

        $vehiculo = DB::transaction(function () use ($datos, $kilometraje) {
            $vehiculo = Vehiculo::create($datos)->fresh(); // fresh: trae el rendimiento por defecto de la base

            if ($kilometraje !== null) {
                app(RendimientoVehiculoService::class)
                    ->registrarLecturaInicial($vehiculo, (int) $kilometraje, (float) $vehiculo->rendimiento_km_litro);
            }

            return $vehiculo;
        });

        return response()->json($vehiculo, 201);
    }

    public function show(string $id)
    {
        return Vehiculo::findOrFail($id);
    }

    public function update(Request $request, string $id)
    {
        $vehiculo = Vehiculo::findOrFail($id);

        $datos = $request->validate([
            // ignore(): permite conservar su propia placa sin error de "ya existe"
            'placa'            => ['sometimes', 'string', 'min:4', 'max:15', 'regex:' . ReglasEntrada::PLACA, Rule::unique('vehiculos', 'placa')->ignore($vehiculo->id)],
            'marca'            => ['sometimes', 'string', 'max:50', 'regex:' . ReglasEntrada::MARCA_MODELO],
            'modelo'           => ['sometimes', 'string', 'max:80', 'regex:' . ReglasEntrada::MARCA_MODELO],
            'anio'             => 'nullable|integer|between:1980,' . (now()->year + 1),
            'tipo_combustible' => 'sometimes|in:diesel,gasolina',
            'rendimiento_km_litro' => 'sometimes|numeric|between:0.01,99.99',
            'activo'           => 'sometimes|boolean',
        ], ReglasEntrada::MENSAJES);

        $antes = $vehiculo->only(array_keys($datos));
        $vehiculo->update($datos);

        $cambios = Auditoria::diferencias($antes, $vehiculo->only(array_keys($datos)));
        if ($cambios) {
            $accion = array_key_exists('activo', $cambios)
                ? ($vehiculo->activo ? 'vehiculo.reactivado' : 'vehiculo.desactivado')
                : 'vehiculo.editado';
            Auditoria::registrar($accion, $vehiculo, ['cambios' => $cambios]);
        }

        return $vehiculo;
    }

    // No se borra: se desactiva para conservar el historial de órdenes
    public function destroy(string $id)
    {
        $vehiculo = Vehiculo::findOrFail($id);
        $vehiculo->update(['activo' => false]);

        Auditoria::registrar('vehiculo.desactivado', $vehiculo);

        return response()->noContent();
    }

    // Nueva base del odómetro (vehículo sin lecturas o cambio de tablero). Acepta un km menor
    // al último registrado: la cadena de rendimientos vuelve a empezar desde aquí.
    public function lecturaInicial(Request $request, string $id, RendimientoVehiculoService $rendimientos)
    {
        $vehiculo = Vehiculo::findOrFail($id);

        $datos = $request->validate([
            'kilometraje' => 'required|integer|min:0|max:9999999',
            'nota'        => 'required|string|min:5|max:500',
        ], ReglasEntrada::MENSAJES + [
            'nota.required' => 'Indica el motivo de la nueva lectura inicial.',
            'nota.min'      => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        $anterior = $rendimientos->ultimaLectura($vehiculo->id)?->kilometraje;

        $lectura = $rendimientos->registrarLecturaInicial(
            $vehiculo,
            (int) $datos['kilometraje'],
            (float) $vehiculo->rendimiento_km_litro,
            $datos['nota']
        );

        Auditoria::registrar('vehiculo.lectura_inicial', $vehiculo, [
            'antes'   => ['kilometraje' => $anterior],
            'despues' => ['kilometraje' => $lectura->kilometraje, 'nota' => $datos['nota']],
        ]);

        return response()->json($lectura, 201);
    }

    // Vuelve a activar un vehículo desactivado
    public function reactivar(string $id)
    {
        $vehiculo = Vehiculo::findOrFail($id);
        $vehiculo->update(['activo' => true]);

        Auditoria::registrar('vehiculo.reactivado', $vehiculo);

        return $vehiculo;
    }

    // Sube o reemplaza la foto del vehículo (multipart, campo "foto").
    // Si ya tenía una, se borra el archivo anterior.
    public function subirFoto(Request $request, string $id)
    {
        $vehiculo = Vehiculo::findOrFail($id);

        $request->validate([
            'foto' => 'required|image|mimes:jpg,jpeg,png|max:5120',
        ], ReglasEntrada::MENSAJES);

        $anterior = $vehiculo->foto_ruta;

        $vehiculo->foto_ruta = $request->file('foto')->store("vehiculos/{$vehiculo->id}", 'local');
        $vehiculo->save();

        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        return $vehiculo->fresh();
    }

    // Quita la foto: borra el archivo y deja foto_ruta en null
    public function quitarFoto(string $id)
    {
        $vehiculo = Vehiculo::findOrFail($id);

        if ($vehiculo->foto_ruta) {
            Storage::disk('local')->delete($vehiculo->foto_ruta);
            $vehiculo->foto_ruta = null;
            $vehiculo->save();
        }

        return $vehiculo->fresh();
    }

    // Sirve la foto desde el disco privado a cualquier usuario con token válido
    public function verFoto(string $id)
    {
        $vehiculo = Vehiculo::findOrFail($id);

        abort_unless(
            $vehiculo->foto_ruta && Storage::disk('local')->exists($vehiculo->foto_ruta),
            404
        );

        return Storage::disk('local')->response($vehiculo->foto_ruta, null, [
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
