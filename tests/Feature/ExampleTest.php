<?php

use Database\Seeders\RoleSeeder;

test('la raíz muestra el login a quien no ha ingresado', function () {
    $this->get('/')->assertRedirect('/dashboard');

    $this->followingRedirects()->get('/')
        ->assertOk()
        ->assertSeeVolt('pages.auth.login');
});

test('la raíz lleva a su panel a quien ya ingresó', function () {
    $this->seed(RoleSeeder::class);

    $this->actingAs(usuarioConRol('coordinador'))
        ->followingRedirects()->get('/')
        ->assertOk()
        ->assertDontSeeVolt('pages.auth.login');
});
