<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

test('login screen can be rendered with forgot password and register links', function () {
    $response = $this->get(route('login'));

    $response
        ->assertOk()
        ->assertSee('Chào mừng trở lại')
        ->assertSee('Hiện mật khẩu')
        ->assertSee('data-password-eye', false)
        ->assertSee('data-password-eye-off', false)
        ->assertDontSee('title="Hiện mật khẩu"', false)
        ->assertSee('Mật khẩu có khoảng trắng ở đầu hoặc cuối')
        ->assertSee('Quên mật khẩu?')
        ->assertSee(route('password.request'))
        ->assertSee(route('register'));
});

test('login opens the home page for the authenticated account', function (string $role, string $destination, bool $coursesEnabled): void {
    config(['course-basic.enabled' => $coursesEnabled]);
    $user = User::factory()->create(['role' => $role, 'password' => 'ValidPass123!']);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'ValidPass123!',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirectToRoute($destination);

    $this->assertAuthenticatedAs($user);
    $this->get(route($destination))->assertOk();
    $this->get(route('login'))->assertRedirectToRoute($destination);
})->with([
    ['admin', 'filament.admin.pages.admin-dashboard', true],
    ['instructor', 'instructor.courses.index', true],
    ['instructor', 'filament.instructor.pages.instructor-revenue-overview', false],
    ['student', 'home', true],
]);

test('a locked or deleted admin cannot start a session through the public login', function (string $state): void {
    $user = User::factory()->admin()->create(['password' => 'ValidPass123!']);

    if ($state === 'deleted') {
        $user->delete();
    } else {
        $user->forceFill(['status' => 'locked'])->save();
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'ValidPass123!'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
})->with(['locked', 'deleted']);

test('login returns an administrator to the requested protected page', function (): void {
    $user = User::factory()->admin()->create(['password' => 'ValidPass123!']);
    $requestedPage = route('filament.admin.resources.students.index');
    $this->get($requestedPage)->assertRedirectToRoute('filament.admin.auth.login');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'ValidPass123!'])
        ->assertRedirect($requestedPage);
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
        ->assertSee('Email hoặc mật khẩu không đúng. Vui lòng nhập lại.')
        ->assertDontSee('wrong-password');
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

test('authentication forms can redisplay a validation error for a malformed email', function (string $form, string $action): void {
    $parameters = $form === 'password.reset' ? ['token' => 'example'] : [];
    $this->followingRedirects()->from(route($form, $parameters))
        ->post(route($action), ['email' => ['invalid']])
        ->assertOk()->assertViewHas('errors', fn ($errors): bool => $errors->has('email'));
})->with([
    ['login', 'login.store'],
    ['register', 'register.store'],
    ['password.request', 'password.email'],
    ['password.reset', 'password.update'],
]);
