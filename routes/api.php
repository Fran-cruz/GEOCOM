<?php


use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CombustibleController;
use App\Http\Controllers\Api\ConductorController;
use App\Http\Controllers\Api\EvidenciaController;
use App\Http\Controllers\Api\GasolineraController;
use App\Http\Controllers\Api\OrdenController;
use App\Http\Controllers\Api\RendimientoVehiculoController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\SolicitudController;
use App\Http\Controllers\Api\VehiculoController;
use Illuminate\Support\Facades\Route;

// Pública: único endpoint que no requiere token
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'can:usuario-activo'])->group(function () {

    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('yo', [AuthController::class, 'yo']);
    Route::put('perfil', [AuthController::class, 'actualizarPerfil']);
    Route::put('perfil/contrasena', [AuthController::class, 'cambiarMiContrasena'])->middleware('throttle:6,1');
    Route::post('verificar-contrasena', [AuthController::class, 'verificarContrasena'])->middleware('throttle:verificar-contrasena');

    // --- Solo conductor ---
    Route::middleware('can:conductor')->group(function () {
        Route::post('solicitudes', [SolicitudController::class, 'store']);
        Route::post('ordenes/escanear', [OrdenController::class, 'escanear'])->middleware('throttle:escaneo-qr');
        Route::post('ordenes/{id}/abrir', [OrdenController::class, 'abrir']);
        Route::post('detalle-ordenes/{id}/evidencia', [OrdenController::class, 'subirEvidencia']);
    });

    // --- Todos los roles (el controlador filtra según quién consulta) ---
    Route::get('vehiculos', [VehiculoController::class, 'index']);
    Route::get('vehiculos/{id}/foto', [VehiculoController::class, 'verFoto'])->name('vehiculos.foto');
    Route::get('combustibles', [CombustibleController::class, 'index']);
    Route::get('combustibles/historial', [CombustibleController::class, 'historial']);
    Route::get('solicitudes', [SolicitudController::class, 'index']);
    Route::get('solicitudes/{id}', [SolicitudController::class, 'show']);
    // Conductor (la suya) o admin (cualquiera): el controlador decide según quién llama
    Route::put('solicitudes/{id}', [SolicitudController::class, 'update']);
    Route::get('ordenes', [OrdenController::class, 'index']);
    Route::get('ordenes/{id}', [OrdenController::class, 'show']);

    // --- Admin y contabilidad: solo lectura ---
    Route::middleware('can:consulta')->group(function () {
        Route::get('evidencias/{id}', [EvidenciaController::class, 'ver'])
            ->name('evidencias.ver');
        Route::apiResource('conductores', ConductorController::class)->only(['index', 'show']);
        Route::apiResource('vehiculos', VehiculoController::class)->only(['show']);
        Route::get('vehiculos/{id}/rendimientos', [RendimientoVehiculoController::class, 'index']); // historial para la gráfica
        Route::apiResource('gasolineras', GasolineraController::class)->only(['index', 'show']);
        Route::get('reportes/por-conductor', [ReporteController::class, 'porConductor']);
        Route::get('reportes/por-gasolinera', [ReporteController::class, 'porGasolinera']);
        Route::get('reportes/resumen', [ReporteController::class, 'resumen']);
        Route::get('reportes/exportar', [ReporteController::class, 'exportar']);
        Route::get('reportes/conductor/{id}', [ReporteController::class, 'detalleConductor']);
        Route::get('reportes/gasolinera/{id}', [ReporteController::class, 'detalleGasolinera']);
    });

    // --- Solo administrador: crear, editar, desactivar y asignar montos ---
    Route::middleware('can:admin')->group(function () {
        Route::post('usuarios', [AuthController::class, 'crearUsuario']);
        Route::get('usuarios', [AuthController::class, 'listarUsuarios']);
        Route::put('usuarios/{id}/estado', [AuthController::class, 'cambiarEstado']);
        Route::put('usuarios/{id}/contrasena', [AuthController::class, 'cambiarContrasena']);
        Route::apiResource('conductores', ConductorController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('vehiculos', VehiculoController::class)->only(['store', 'update', 'destroy']);
        Route::post('vehiculos/{id}/reactivar', [VehiculoController::class, 'reactivar']);
        Route::post('vehiculos/{id}/lectura-inicial', [VehiculoController::class, 'lecturaInicial']);
        Route::put('rendimientos-vehiculo/{id}', [RendimientoVehiculoController::class, 'corregir']); // corregir una lectura
        Route::post('vehiculos/{id}/foto', [VehiculoController::class, 'subirFoto']);
        Route::delete('vehiculos/{id}/foto', [VehiculoController::class, 'quitarFoto']);
        Route::apiResource('gasolineras', GasolineraController::class)->only(['store', 'update', 'destroy']);
        Route::post('ordenes', [OrdenController::class, 'store']); // asignar montos y generar la orden
        Route::post('ordenes/estimar', [OrdenController::class, 'estimar']);
        Route::put('ordenes/{id}', [OrdenController::class, 'update']); // corregir una orden en curso
        Route::post('ordenes/{id}/rehabilitar', [OrdenController::class, 'rehabilitar']);
        Route::post('solicitudes/{id}/rechazar', [SolicitudController::class, 'rechazar']); // rechazar solicitud pendiente
    });
});
