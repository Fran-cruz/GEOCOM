<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\SetPortalLocale::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        // No hay pantalla web de login: sin token se responde 401, nunca una redirección
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // En el API todo error sale en JSON, aunque el cliente no mande Accept: application/json
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Formato único de error en api/*: { "message": "...", "errors": { campo: [...] } }.
        // Las validaciones ya salen así; el resto (abort, 401, 403, 404, 429, 500) se adapta.
        $exceptions->render(function (Throwable $e, Request $request) {
            // Una HttpResponseException ya trae su respuesta armada (por ejemplo la del
            // limitador de intentos con su 429 y Retry-After): se deja tal cual.
            if (! $request->is('api/*') || $e instanceof ValidationException || $e instanceof HttpResponseException) {
                return null;
            }

            $estado = match (true) {
                $e instanceof AuthenticationException => 401,
                $e instanceof ModelNotFoundException  => 404,
                $e instanceof HttpExceptionInterface  => $e->getStatusCode(),
                default                               => 500,
            };

            $porDefecto = [
                401 => 'Tu sesión expiró o no es válida. Inicia sesión de nuevo.',
                403 => 'No tienes permiso para hacer esto.',
                404 => 'No se encontró lo que buscabas.',
                405 => 'Método no permitido para esta ruta.',
                413 => 'El archivo es demasiado grande.',
                419 => 'La sesión expiró. Intenta de nuevo.',
                429 => 'Demasiados intentos. Espera un momento e intenta de nuevo.',
                500 => 'Ocurrió un error en el servidor. Intenta de nuevo más tarde.',
                503 => 'El servicio no está disponible en este momento.',
            ];

            // Se respeta el mensaje propio (abort(422, '...')); los textos internos
            // del framework, en inglés, se cambian por uno en español.
            $mensaje = $e->getMessage();
            $esTextoInterno = $mensaje === ''
                || $e instanceof AuthenticationException
                || $e instanceof ModelNotFoundException
                || $e->getPrevious() instanceof ModelNotFoundException
                || in_array($mensaje, ['This action is unauthorized.', 'Too Many Attempts.', 'Unauthenticated.'], true)
                || str_starts_with($mensaje, 'The route ')
                || str_starts_with($mensaje, 'No query results')
                || ($estado >= 500 && ! config('app.debug'));

            if ($esTextoInterno) {
                $mensaje = $porDefecto[$estado] ?? ($estado >= 500 ? $porDefecto[500] : 'No se pudo completar la solicitud.');
            }

            $cuerpo = ['message' => $mensaje, 'errors' => (object) []];

            if (config('app.debug') && $estado >= 500) {
                $cuerpo['exception'] = get_class($e);
                $cuerpo['detalle'] = $e->getMessage();
            }

            $encabezados = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

            return response()->json($cuerpo, $estado, $encabezados);
        });
    })->create();
