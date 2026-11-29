<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'accion' => ['nullable', 'string', 'max:100'],
            'entidad' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        return Inertia::render('Auditoria/Index', [
            'registros' => Auditoria::with('usuario:id,name,email')
                ->when($filtros['accion'] ?? null, fn ($query, $accion) => $query->where('accion', $accion))
                ->when($filtros['entidad'] ?? null, fn ($query, $entidad) => $query->where('entidad', $entidad))
                ->when($filtros['desde'] ?? null, fn ($query, $desde) => $query->whereDate('created_at', '>=', $desde))
                ->when($filtros['hasta'] ?? null, fn ($query, $hasta) => $query->whereDate('created_at', '<=', $hasta))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'filtros' => $filtros,
        ]);
    }
}
