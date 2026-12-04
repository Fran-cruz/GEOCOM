<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ReglasEntrada;
use App\Models\Gasolinera;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GasolineraController extends Controller
{
    public function index()
    {
        return Gasolinera::orderBy('nombre')->paginate(30);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre'    => ['required', 'string', 'min:2', 'max:100', 'regex:' . ReglasEntrada::GASOLINERA],
            'direccion' => ['nullable', 'string', 'max:255', 'regex:' . ReglasEntrada::DIRECCION],
            'requiere_qr' => 'sometimes|boolean',
            'codigo_qr' => [
                Rule::requiredIf(fn () => $request->boolean('requiere_qr', true)),
                'nullable',
                'string',
                'max:100',
                'unique:gasolineras,codigo_qr',
            ], // texto del QR físico
        ], ReglasEntrada::MENSAJES);

        return response()->json(Gasolinera::create($datos), 201);
    }

    public function show(string $id)
    {
        return Gasolinera::findOrFail($id);
    }

    public function update(Request $request, string $id)
    {
        $gasolinera = Gasolinera::findOrFail($id);

        $datos = $request->validate([
            'nombre'    => ['sometimes', 'string', 'min:2', 'max:100', 'regex:' . ReglasEntrada::GASOLINERA],
            'direccion' => ['nullable', 'string', 'max:255', 'regex:' . ReglasEntrada::DIRECCION],
            // ignore(): permite conservar su propio código sin error de "ya existe"
            'codigo_qr' => ['sometimes', 'string', 'max:100', Rule::unique('gasolineras', 'codigo_qr')->ignore($gasolinera->id)],
            'activo'    => 'sometimes|boolean',
            'requiere_qr' => 'sometimes|boolean',
        ], ReglasEntrada::MENSAJES);

        $requiereQr = $datos['requiere_qr'] ?? $gasolinera->requiere_qr;
        $codigoQr = $datos['codigo_qr'] ?? $gasolinera->codigo_qr;

        if ($requiereQr && ! filled($codigoQr)) {
            throw ValidationException::withMessages([
                'codigo_qr' => 'El código QR es obligatorio cuando la gasolinera requiere QR.',
            ]);
        }

        $gasolinera->update($datos);

        return $gasolinera;
    }

    // No se borra: se desactiva para conservar el historial de órdenes
    public function destroy(string $id)
    {
        Gasolinera::findOrFail($id)->update(['activo' => false]);

        return response()->noContent();
    }
}
