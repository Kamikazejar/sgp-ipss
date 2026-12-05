<?php

namespace Tests\Feature\Auth;

use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

test('password can be updated', function () {
    $user = Usuario::factory()->create();

    $this->actingAs($user);

    $component = Volt::test('profile.update-password-form')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $component
        ->assertHasNoErrors()
        ->assertNoRedirect();

    $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
});

test('correct password must be provided to update password', function () {
    $user = Usuario::factory()->create();

    $this->actingAs($user);

    $component = Volt::test('profile.update-password-form')
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $component
        ->assertHasErrors(['current_password'])
        ->assertNoRedirect();

    expect($component->errors()->first('current_password'))->toBe('La contraseña actual no es correcta.');
});

test('the new password must be confirmed and have at least 8 characters', function () {
    $user = Usuario::factory()->create();

    $component = Volt::actingAs($user)
        ->test('profile.update-password-form')
        ->set('current_password', 'password')
        ->set('password', 'corta')
        ->set('password_confirmation', 'distinta')
        ->call('updatePassword')
        ->assertHasErrors(['password']);

    expect($component->errors()->get('password'))->toContain(
        'La nueva contraseña debe tener al menos 8 caracteres.',
        'La confirmación no coincide con la nueva contraseña.',
    );

    $this->assertTrue(Hash::check('password', $user->refresh()->password));
});
