<?php

use App\Modules\Auth\Http\Middleware\ApplySimulatedRole;
use App\Modules\Auth\Http\Middleware\EnsureUserIsActive;
use App\Shared\Exceptions\DomainException;
use App\Shared\Http\ApiError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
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
    // Los comandos viven en su módulo; Laravel solo descubre app/Console/Commands.
    ->withCommands([
        __DIR__.'/../app/Modules/Auth/Console',
        __DIR__.'/../app/Modules/Fuel/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum inicia la sesión (cookie y CSRF) en las peticiones a /api que
        // vienen del frontend, es decir, de SANCTUM_STATEFUL_DOMAINS.
        $middleware->statefulApi();

        // No existe una página de login en el backend: un invitado nunca se
        // redirige, recibe un 401 en el formato de error común.
        $middleware->redirectGuestsTo(fn () => null);

        // Un usuario desactivado pierde su sesión en la siguiente petición.
        // Con un rol simulado (solo root), los permisos que se revisan son los suyos.
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'simulated-role' => ApplySimulatedRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Único punto donde los errores de la API se convierten en respuestas HTTP.
        // Cada callback devuelve null fuera de /api para que la web conserve el
        // comportamiento por defecto de Laravel. Gana el primero que responde.
        $isApi = fn (Request $request): bool => $request->is('api/*');

        $exceptions->render(fn (DomainException $e, Request $request) => $isApi($request)
            ? ApiError::response($e->errorCode(), $e->getMessage(), $e->status(), $e->details())
            : null);

        $exceptions->render(fn (ValidationException $e, Request $request) => $isApi($request)
            ? ApiError::response(
                'VALIDATION_ERROR',
                'Los datos enviados no son válidos.',
                $e->status,
                ApiError::validationDetails($e->errors()),
            )
            : null);

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $isApi($request)
            ? ApiError::response('UNAUTHENTICATED', 'No autenticado.', 401)
            : null);

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            [$code, $message] = match ($e->getStatusCode()) {
                403 => ['FORBIDDEN', 'No tienes permiso para realizar esta acción.'],
                404 => ['NOT_FOUND', 'Recurso no encontrado.'],
                405 => ['METHOD_NOT_ALLOWED', 'Método no permitido para esta ruta.'],
                // Falta o venció el token CSRF de la sesión (cookie XSRF-TOKEN).
                419 => ['CSRF_TOKEN_MISMATCH', 'Tu sesión expiró. Recarga la página e inténtalo de nuevo.'],
                429 => ['TOO_MANY_REQUESTS', 'Demasiadas solicitudes. Intenta de nuevo en unos momentos.'],
                default => ['HTTP_ERROR', 'No se pudo procesar la solicitud.'],
            };

            return ApiError::response($code, $message, $e->getStatusCode(), headers: $e->getHeaders());
        });

        // Cualquier otro error: sin trazas hacia el cliente; el detalle queda en el log.
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request) || $e instanceof HttpResponseException) {
                return null;
            }

            return ApiError::response('INTERNAL_ERROR', 'Error interno del servidor.', 500);
        });
    })->create();
