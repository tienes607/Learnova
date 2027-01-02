<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('active instructor can open the account settings section from the sidebar', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->get(route('instructor.profile.edit'))
        ->assertOk()
        ->assertSee('Cài đặt tài khoản')
        ->assertSee('Kinh nghiệm')
        ->assertDontSee('Chưa có nội dung');
});

test('instructor account settings enforce rollout flag authentication and instructor access', function (): void {
    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.profile.edit'))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.profile.edit'))->assertUnauthorized();

    $student = User::factory()->create();
    $this->actingAs($student)->get(route('instructor.profile.edit'))->assertForbidden();

    $lockedInstructor = User::factory()->instructor()->locked()->create();
    $this->actingAs($lockedInstructor)
        ->get(route('instructor.profile.edit'))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
    $this->assertGuest();
});
