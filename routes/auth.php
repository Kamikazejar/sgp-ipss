<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// El login siempre existe: es adonde se envía a quien no ha ingresado. Con
// INGRESO_LOCAL=false muestra el aviso de ingresar con Microsoft en vez del formulario.
Route::middleware('guest')->group(function () {
    Volt::route('login', 'pages.auth.login')
        ->name('login');
});

// Interruptor INGRESO_LOCAL (config/sgp.php). Con false estas rutas no existen (404):
// en la versión oficial no hay registro ni contraseñas, se ingresa con Microsoft.
// No hay verificación de correo: en la demo los correos son inventados, y con
// Microsoft la cuenta institucional ya está verificada.
if (config('sgp.ingreso_local')) {
    Route::middleware('guest')->group(function () {
        Volt::route('register', 'pages.auth.register')
            ->name('register');

        Volt::route('forgot-password', 'pages.auth.forgot-password')
            ->name('password.request');

        Volt::route('reset-password/{token}', 'pages.auth.reset-password')
            ->name('password.reset');
    });

    Route::middleware('auth')->group(function () {
        Volt::route('confirm-password', 'pages.auth.confirm-password')
            ->name('password.confirm');
    });
}
