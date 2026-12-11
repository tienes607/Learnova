<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

test('forgot password screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response
        ->assertOk()
        ->assertSee('Quên mật khẩu?')
        ->assertSee('Email đăng ký')
        ->assertSee(route('login'));
});

test('submitting registered email redirects directly to reset password page', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $response = $this->post(route('password.email'), [
        'email' => '  MinhAnh@Learnova.VN ',
    ]);

    $response->assertRedirect();

    $location = (string) $response->headers->get('Location');
    expect($location)->toContain('/reset-password/')
        ->and($location)->toContain('email=minhanh%40learnova.vn');

    $this->get($location)
        ->assertOk()
        ->assertSee('Đặt mật khẩu mới')
        ->assertSee('Mật khẩu mới')
        ->assertSee('Xác nhận mật khẩu mới');
});

test('submitting unregistered email returns validation error', function () {
    $response = $this->from(route('password.request'))->post(route('password.email'), [
        'email' => 'unknown@learnova.vn',
    ]);

    $response
        ->assertRedirect(route('password.request', absolute: false))
        ->assertSessionHasErrors([
            'email' => 'Email này chưa được đăng ký trong hệ thống.',
        ]);
});

test('reset password screen can be rendered with valid token', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);
    $token = Password::broker()->createToken($user);

    $response = $this->get(route('password.reset', [
        'token' => $token,
        'email' => $user->email,
    ]));

    $response
        ->assertOk()
        ->assertSee('Đặt mật khẩu mới');
});

test('password can be reset with valid token and new password', function () {
    Event::fake([PasswordReset::class]);

    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);
    $token = Password::broker()->createToken($user);

    $response = $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newpass123',
        'password_confirmation' => 'newpass123',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login', absolute: false))
        ->assertSessionHas('status', 'Đặt lại mật khẩu thành công! Vui lòng đăng nhập bằng mật khẩu mới.');

    expect(Hash::check('newpass123', $user->fresh()->password))->toBeTrue();

    Event::assertDispatched(PasswordReset::class);
});

test('reset password fails when new password is shorter than 6 characters', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);
    $token = Password::broker()->createToken($user);
    $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

    $response = $this->from($resetUrl)->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => '12345',
        'password_confirmation' => '12345',
    ]);

    $response
        ->assertRedirect($resetUrl)
        ->assertSessionHasErrors([
            'password' => 'Mật khẩu mới phải có ít nhất 6 ký tự.',
        ]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('reset password fails when confirmation password does not match', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);
    $token = Password::broker()->createToken($user);
    $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

    $response = $this->from($resetUrl)->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newpass123',
        'password_confirmation' => 'mismatch123',
    ]);

    $response
        ->assertRedirect($resetUrl)
        ->assertSessionHasErrors([
            'password_confirmation' => 'Xác nhận mật khẩu mới không khớp. Vui lòng nhập lại.',
        ]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
