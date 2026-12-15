<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(DatabaseTransactions::class);

test('forgot password screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response
        ->assertOk()
        ->assertSee('Quên mật khẩu?')
        ->assertSee('Email đăng ký')
        ->assertSee(route('login'))
        ->assertSee('data-theme="learnova"', false)
        ->assertSee('learnova-control', false)
        ->assertSee('learnova-primary', false);
});

test('the reset link is delivered to the registered mailbox', function (): void {
    Notification::fake();
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $response = $this->post(route('password.email'), [
        'email' => '  MinhAnh@Learnova.VN ',
    ]);

    $response->assertRedirectToRoute('password.request')->assertSessionHas('status');
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $url = $notification->toMail($user)->actionUrl;
        $this->get($url)->assertOk()->assertSee('Đặt mật khẩu mới');

        return Password::tokenExists($user, $notification->token);
    });
});

test('ineligible reset requests receive the same confirmation without mail', function (string $state): void {
    Notification::fake();
    $email = 'unavailable@example.test';
    if ($state === 'locked') {
        User::factory()->locked()->create(['email' => $email]);
    }

    $this->followingRedirects()->post(route('password.email'), ['email' => $email])
        ->assertOk()->assertSee('Nếu tài khoản đang hoạt động, vui lòng kiểm tra email để đặt lại mật khẩu.');
    Notification::assertNothingSent();
})->with(['unknown', 'locked']);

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

test('the reset form displays the error when the link is invalid', function (): void {
    $user = User::factory()->create(['password' => 'OriginalPass123!']);
    $url = route('password.reset', ['token' => 'invalid', 'email' => $user->email]);

    $this->followingRedirects()->from($url)->post(route('password.update'), [
        'token' => 'invalid',
        'email' => $user->email,
        'password' => 'NewPass123!',
        'password_confirmation' => 'NewPass123!',
    ])->assertOk()->assertSee('Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.');

    expect(Hash::check('OriginalPass123!', $user->fresh()->password))->toBeTrue();
});

test('reset password fails when new password is shorter than 6 characters', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
        'password' => 'password',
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
        'password' => 'password',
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
