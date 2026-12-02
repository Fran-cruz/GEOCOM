<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class CierreContableController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['estado' => ['nullable', 'in:pendiente,cerrada']]);

        return Inertia::render('CierreContable/Index', [
            'detalles' => ['data' => [], 'links' => []],
            'filtros' => $filters,
            'resumen' => ['pendientes' => 0, 'cerradas' => 0, 'monto_contabilizado' => 0],
            'puede_cerrar' => false,
            'puede_reabrir' => false,
            'api_disponible' => false,
        ]);
    }

    public function guardar()
    {
        return back()->with('error', 'El cierre contable no está disponible: Railway aún no publica este endpoint.');
    }

    public function cerrar()
    {
        return back()->with('error', 'El cierre contable no está disponible: Railway aún no publica este endpoint.');
    }

    public function reabrir()
    {
        return back()->with('error', 'La reapertura contable no está disponible: Railway aún no publica este endpoint.');
    }
}
