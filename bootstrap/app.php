<?php

use App\Http\Middleware\CuentaActiva;
use App\Http\Middleware\PerfilEstudianteCompleto;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'perfil.estudiante' => PerfilEstudianteCompleto::class,
        ]);

        // En todas las páginas: una cuenta desactivada pierde la sesión que tenía abierta.
        $middleware->web(append: [
            CuentaActiva::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Sesión expirada (30 minutos sin actividad): al enviar un formulario, el token CSRF
        // ya no vale (419). En vez de la página "Page Expired", al inicio de sesión con un
        // aviso. Las peticiones de Livewire las maneja resources/views/partials/sesion-expirada.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && ! $request->expectsJson() && ! $request->hasHeader('X-Livewire')) {
                return redirect()->route('session.expired');
            }
        });
    })->create();
