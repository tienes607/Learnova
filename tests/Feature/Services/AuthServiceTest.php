<?php

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

test('auth service detects existing email case-insensitively', function () {
    User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $service = app(AuthService::class);

    expect($service->emailExists('  MinhAnh@Learnova.VN '))->toBeTrue()
        ->and($service->emailExists('other@learnova.vn'))->toBeFalse();
});

test('auth service registers a student with hashed password and defaults', function () {
    Event::fake([Registered::class]);

    $service = app(AuthService::class);

    $user = $service->registerStudent([
        'email' => '  HocVien@Learnova.vn ',
        'password' => 'secret12',
    ]);

    expect($user->email)->toBe('hocvien@learnova.vn')
        ->and($user->name)->toBe('hocvien')
        ->and($user->role)->toBe(User::ROLE_STUDENT)
        ->and($user->status)->toBe(User::STATUS_ACTIVE)
        ->and(Hash::check('secret12', $user->password))->toBeTrue();

    Event::assertDispatched(Registered::class);
});

test('auth service rejects duplicate email even when called directly', function () {
    User::factory()->create([
        'email' => 'existing@learnova.vn',
    ]);

    $service = app(AuthService::class);

    expect(fn () => $service->registerStudent([
        'email' => 'EXISTING@learnova.vn',
        'password' => 'secret12',
    ]))->toThrow(ValidationException::class);
});

test('auth service authenticates active user with valid credentials', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
        'password' => 'password',
    ]);

    $service = app(AuthService::class);

    $authenticatedUser = $service->login('  MinhAnh@Learnova.VN ', 'password');

    expect($authenticatedUser->id)->toBe($user->id);
    $this->assertAuthenticatedAs($user);
});

test('auth service rejects login with invalid credentials or inactive user', function () {
    User::factory()->create([
        'email' => 'active@learnova.vn',
        'status' => User::STATUS_ACTIVE,
    ]);

    User::factory()->locked()->create([
        'email' => 'inactive@learnova.vn',
        'password' => 'password',
    ]);

    $service = app(AuthService::class);

    expect(fn () => $service->login('active@learnova.vn', 'wrong-password'))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->login('inactive@learnova.vn', 'password'))
        ->toThrow(ValidationException::class);

    $this->assertGuest();
});

test('auth service resets the password with the token sent to the user', function () {
    Notification::fake();
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $service = app(AuthService::class);
    $service->sendPasswordResetLink('  MinhAnh@Learnova.VN ');
    $notification = Notification::sent($user, ResetPassword::class)->sole();

    $service->resetPassword([
        'token' => $notification->token,
        'email' => $user->email,
        'password' => 'newsecret1',
        'password_confirmation' => 'newsecret1',
    ]);

    expect(Hash::check('newsecret1', $user->fresh()->password))->toBeTrue();
});

test('auth service rejects reset password when password is too short or mismatched', function () {
    $user = User::factory()->create([
        'email' => 'minhanh@learnova.vn',
    ]);

    $service = app(AuthService::class);
    $token = Password::createToken($user);

    expect(fn () => $service->resetPassword([
        'token' => $token,
        'email' => $user->email,
        'password' => '12345',
        'password_confirmation' => '12345',
    ]))->toThrow(ValidationException::class)
        ->and(fn () => $service->resetPassword([
            'token' => $token,
            'email' => $user->email,
            'password' => '123456',
            'password_confirmation' => '654321',
        ]))->toThrow(ValidationException::class);
});
