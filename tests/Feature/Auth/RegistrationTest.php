<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response
        ->assertOk()
        ->assertSee('Đăng ký tài khoản mới')
        ->assertSee('Email')
        ->assertSee('Mật khẩu')
        ->assertSee('Xác nhận mật khẩu');
});

test('new users can register and see success alert', function () {
    Event::fake([Registered::class]);

    $response = $this->post(route('register.store'), [
        'email' => 'minhanh@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '123456',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHas('success', 'Đăng ký tài khoản thành công!');

    $this->assertGuest();

    $this->assertDatabaseHas('users', [
        'email' => 'minhanh@learnova.vn',
        'name' => 'minhanh',
        'role' => 'student',
        'status' => 'active',
    ]);

    Event::assertDispatched(Registered::class);
});

test('registration success alert is rendered on the registration page', function () {
    $response = $this->followingRedirects()->post(route('register.store'), [
        'email' => 'student@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '123456',
    ]);

    $response
        ->assertOk()
        ->assertSee('Đăng ký tài khoản thành công!');
});

test('registration fails when email already exists in database', function () {
    User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $response = $this->from(route('register'))->post(route('register.store'), [
        'email' => 'MinhAnh@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '123456',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors([
            'email' => 'Email này đã tồn tại trong hệ thống.',
        ]);

    $this->assertDatabaseCount('users', 1);
});

test('registration fails when password is under 6 characters', function () {
    $response = $this->from(route('register'))->post(route('register.store'), [
        'email' => 'new@learnova.vn',
        'password' => '12345',
        'password_confirmation' => '12345',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors([
            'password' => 'Mật khẩu phải có ít nhất 6 ký tự.',
        ]);

    $this->assertDatabaseMissing('users', [
        'email' => 'new@learnova.vn',
    ]);
});

test('registration fails when password confirmation does not match', function () {
    $response = $this->from(route('register'))->post(route('register.store'), [
        'email' => 'new@learnova.vn',
        'password' => '123456',
        'password_confirmation' => '654321',
    ]);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors([
            'password_confirmation' => 'Xác nhận mật khẩu không khớp.',
        ]);

    $this->assertDatabaseMissing('users', [
        'email' => 'new@learnova.vn',
    ]);
});

test('registration validates required fields when payload is empty', function () {
    $response = $this->from(route('register'))->post(route('register.store'), []);

    $response
        ->assertRedirect(route('register', absolute: false))
        ->assertSessionHasErrors(['email', 'password', 'password_confirmation']);

    $this->assertDatabaseCount('users', 0);
});
