<?php

use App\Models\User;

test('login screen can be rendered with forgot password and register links', function () {
    $response = $this->get(route('login'));

    $response
        ->assertOk()
        ->assertSee('Chào mừng trở lại')
        ->assertSee('Quên mật khẩu?')
        ->assertSee(route('password.request'))
        ->assertSee(route('register'));
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('login fails and shows warning alert when password is wrong', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $response = $this->followingRedirects()->from(route('login'))->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();

    $response
        ->assertOk()
        ->assertSee('Email hoặc mật khẩu không đúng. Vui lòng nhập lại.');
});

test('login fails and shows warning alert when email does not exist', function () {
    $response = $this->followingRedirects()->from(route('login'))->post(route('login.store'), [
        'email' => 'missing@learnova.vn',
        'password' => 'password',
    ]);

    $this->assertGuest();

    $response
        ->assertOk()
        ->assertSee('Email hoặc mật khẩu không đúng. Vui lòng nhập lại.');
});

test('login validates required fields when payload is empty', function () {
    $response = $this->from(route('login'))->post(route('login.store'), []);

    $this->assertGuest();

    $response
        ->assertRedirect(route('login', absolute: false))
        ->assertSessionHasErrors(['email', 'password']);
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect('/');
});
