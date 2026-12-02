<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'accion' => ['nullable', 'string', 'max:100'],
            'entidad' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        return Inertia::render('Auditoria/Index', [
            'registros' => ['data' => [], 'links' => []],
            'filtros' => $filters,
            'api_disponible' => false,
        ]);
    }
}
