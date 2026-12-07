<?php

namespace Tests\Feature\Auth;

use App\Models\Usuario;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response
        ->assertSeeVolt('pages.auth.forgot-password')
        ->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendPasswordResetLink');

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendPasswordResetLink');

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response
            ->assertSeeVolt('pages.auth.reset-password')
            ->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendPasswordResetLink');

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $component = Volt::test('pages.auth.reset-password', ['token' => $notification->token])
            ->set('email', $user->email)
            ->set('password', 'password')
            ->set('password_confirmation', 'password');

        $component->call('resetPassword');

        $component
            ->assertRedirect('/login')
            ->assertHasNoErrors();

        return true;
    });
});

test('the same message is shown whether or not the email is registered', function () {
    Notification::fake();

    $user = Usuario::factory()->create();
    $mensaje = 'Si el correo está registrado, te enviamos un enlace';

    Volt::test('pages.auth.forgot-password')
        ->set('email', 'nadie@ipss.cl')
        ->call('sendPasswordResetLink')
        ->assertHasNoErrors()
        ->assertSee($mensaje);

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendPasswordResetLink')
        ->assertHasNoErrors()
        ->assertSee($mensaje);

    Notification::assertSentTimes(ResetPassword::class, 1);
});

test('the reset email is in Spanish', function () {
    Notification::fake();

    $user = Usuario::factory()->create(['nombre' => 'Camila']);

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendPasswordResetLink');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $correo = $notification->toMail($user);

        expect($correo->subject)->toContain('Crea una nueva contraseña')
            ->and($correo->greeting)->toBe('Hola, Camila')
            ->and($correo->actionText)->toBe('Crear nueva contraseña')
            ->and($correo->actionUrl)->toContain('/reset-password/'.$notification->token);

        return true;
    });
});

test('an invalid link does not change the password', function () {
    $user = Usuario::factory()->create();

    Volt::test('pages.auth.reset-password', ['token' => 'inventado'])
        ->set('email', $user->email)
        ->set('password', 'nueva-clave')
        ->set('password_confirmation', 'nueva-clave')
        ->call('resetPassword')
        ->assertHasErrors('email')
        ->assertSee('El enlace no es válido o ya venció')
        ->assertNoRedirect();

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('after resetting the password the user can log in with it', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('sendPasswordResetLink');

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        Volt::test('pages.auth.reset-password', ['token' => $notification->token])
            ->set('email', $user->email)
            ->set('password', 'nueva-clave')
            ->set('password_confirmation', 'nueva-clave')
            ->call('resetPassword')
            ->assertRedirect('/login');

        return true;
    });

    expect(Hash::check('nueva-clave', $user->fresh()->password))->toBeTrue();
});
