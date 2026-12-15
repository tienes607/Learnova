<?php

use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('instructor dashboard aggregates only the signed-in instructors courses, students, reviews, and revenue', function (): void {
    $revenueFixture = modelFixture('RevenueAllocation')['models'];
    $instructor = $revenueFixture['Instructor'];
    $allocation = $revenueFixture['RevenueAllocation'];
    $allocation->forceFill([
        'recognized_at' => now(),
        'eligible_at' => now()->subDay(),
    ])->saveOrFail();
    $reviewFixture = modelFixture('Review')['models'];
    $reviewCourse = $reviewFixture['Course'];
    $reviewCourse->forceFill(['instructor_id' => $instructor->getKey()])->saveOrFail();
    $reviewFixture['Enrollment']->forceFill(['enrolled_at' => now()])->saveOrFail();

    $otherRevenueFixture = modelFixture('RevenueAllocation')['models'];
    $otherCourse = $otherRevenueFixture['Course'];
    $otherCourse->forceFill(['title' => 'PRIVATE COURSE FROM ANOTHER INSTRUCTOR'])->saveOrFail();

    $response = $this->actingAs($instructor)
        ->get(route('instructor.dashboard'))
        ->assertOk()
        ->assertSee('Chào buổi')
        ->assertSee('Tổng số khóa học')
        ->assertSee('Học viên duy nhất')
        ->assertSee('Doanh thu giảng viên')
        ->assertSee('Đánh giá trung bình')
        ->assertSee('Khóa học gần đây')
        ->assertDontSee('PRIVATE COURSE FROM ANOTHER INSTRUCTOR');

    $metrics = $response->viewData('metrics');
    expect($metrics['courses']['total'])->toBe(2)
        ->and($metrics['courses']['published'])->toBe(2)
        ->and($metrics['learners']['unique'])->toBe(1)
        ->and($metrics['learners']['enrollments'])->toBe(1)
        ->and($metrics['learners']['recent_enrollments'])->toBe(1)
        ->and($metrics['reviews']['average'])->toBe(5.0)
        ->and($metrics['reviews']['count'])->toBe(1)
        ->and($metrics['revenue']['earned'])->toBe('4 ₫');

    expect($metrics['monthly_revenue'])
        ->toHaveCount(6)
        ->and(collect($metrics['monthly_revenue'])->sum('amount'))->toBe(4);

    $listedCourseIds = $metrics['recent_courses']->modelKeys();
    expect($listedCourseIds)->toContain($reviewCourse->getKey(), $revenueFixture['Course']->getKey())
        ->not->toContain($otherCourse->getKey());

    expect(Review::query()->where('enrollment_id', $reviewFixture['Enrollment']->getKey())->exists())->toBeTrue();
    expect(Enrollment::query()->where('course_id', $otherCourse->getKey())->exists())->toBeFalse();
});

test('dashboard displays useful zero states for an instructor with no courses or activity', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->get(route('instructor.dashboard'))
        ->assertOk()
        ->assertSee('Bạn chưa tạo khóa học nào')
        ->assertSee('Chưa có')
        ->assertSee('0 lượt ghi danh');
});

test('dashboard remains restricted to active instructors and the course rollout flag', function (): void {
    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.dashboard'))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.dashboard'))->assertUnauthorized();

    $student = User::factory()->create();
    $this->actingAs($student)->get(route('instructor.dashboard'))->assertForbidden();

    $lockedInstructor = User::factory()->instructor()->locked()->create();
    $this->actingAs($lockedInstructor)
        ->get(route('instructor.dashboard'))
        ->assertRedirectToRoute('login')
        ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa.']);
});
