<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

test('staff return to their requested panel page after signing in through the shared login', function (string $panel, string $page): void {
    $user = User::factory()->create(['role' => $panel, 'password' => 'ValidPass123!']);
    $destination = route($page);

    $this->get($destination)->assertRedirectToRoute("filament.$panel.auth.login");
    $this->get(route("filament.$panel.auth.login"))->assertRedirectToRoute('login');
    $this->get(route('login'))
        ->assertOk()
        ->assertViewIs('auth.login')
        ->assertSee('data-theme="learnova"', false)
        ->assertSee('learnova-control', false)
        ->assertSee('learnova-primary', false);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'ValidPass123!'])
        ->assertRedirect($destination);

    $this->assertAuthenticatedAs($user);
    $this->get($destination)->assertOk();
})->with([
    ['admin', 'filament.admin.resources.students.index'],
    ['instructor', 'filament.instructor.pages.instructor-cash-flow-history'],
]);

test('instructors signing in from the root instructor link land on the unified course and revenue page', function (): void {
    config(['course-basic.enabled' => true]);
    $instructor = User::factory()->instructor()->create(['password' => 'ValidPass123!']);

    $this->get(route('filament.instructor.pages.instructor-revenue-overview'))
        ->assertRedirectToRoute('filament.instructor.auth.login');
    $this->get(route('filament.instructor.auth.login'))->assertRedirectToRoute('login');

    $this->post(route('login.store'), ['email' => $instructor->email, 'password' => 'ValidPass123!'])
        ->assertRedirectToRoute('instructor.courses.index');

    $this->assertAuthenticatedAs($instructor);
    $this->get(route('instructor.courses.index'))->assertOk()->assertSee('Số dư & doanh thu');
});

test('login opens the account home when the requested panel belongs to another role', function (string $role, string $page, string $home): void {
    config(['course-basic.enabled' => true]);
    $user = User::factory()->create(['role' => $role, 'password' => 'ValidPass123!']);

    $this->get(route($page))->assertRedirect();
    $this->get(route('login'))->assertOk();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'ValidPass123!'])
        ->assertRedirectToRoute($home)
        ->assertSessionMissing('url.intended');

    $this->assertAuthenticatedAs($user);
    $this->get(route($home))->assertOk();
})->with([
    ['student', 'filament.admin.resources.students.index', 'home'],
    ['instructor', 'filament.admin.resources.students.index', 'instructor.courses.index'],
    ['student', 'filament.instructor.pages.instructor-revenue-overview', 'home'],
    ['admin', 'filament.instructor.pages.instructor-revenue-overview', 'filament.admin.pages.admin-dashboard'],
]);

test('invalid credentials or a locked account leave the shared session unauthenticated', function (string $role, string $status, string $password): void {
    $user = User::factory()->create(['role' => $role, 'status' => $status, 'password' => 'ValidPass123!']);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => $password])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
})->with([
    ['admin', 'active', 'WrongPass123!'],
    ['admin', 'locked', 'ValidPass123!'],
    ['instructor', 'locked', 'ValidPass123!'],
]);

test('signed-in accounts cannot open a panel outside their role', function (string $role, string $page): void {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get(route($page))->assertForbidden();
})->with([
    ['admin', 'filament.instructor.pages.instructor-revenue-overview'],
    ['instructor', 'filament.admin.resources.students.index'],
    ['student', 'filament.instructor.pages.instructor-revenue-overview'],
    ['student', 'filament.admin.resources.students.index'],
]);

test('locked staff opening a panel login link see the account error on the shared form', function (string $panel): void {
    $user = User::factory()->create(['role' => $panel, 'status' => 'locked']);

    $this->actingAs($user)->get("/$panel/login")->assertRedirectToRoute('login')->assertSessionHasErrors('email');
    $this->get(route('login'))->assertSee('Tài khoản của bạn đã bị khóa.');
    $this->assertGuest();
})->with(['admin', 'instructor']);
