<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('active instructor can open every unimplemented sidebar section and sees an empty placeholder', function (string $routeName, string $heading): void {
    $instructor = User::factory()->instructor()->create();

    $response = $this->actingAs($instructor)
        ->get(route($routeName))
        ->assertOk()
        ->assertSee($heading)
        ->assertSee('Chưa có nội dung');

    if ($routeName === 'instructor.courses.index') {
        $response->assertSee(route('instructor.courses.create'))
            ->assertSee('Tạo khóa học mới');
    }
})->with([
    'dashboard' => ['instructor.dashboard', 'Tổng quan'],
    'courses index' => ['instructor.courses.index', 'Khóa học của tôi'],
    'students' => ['instructor.students.index', 'Học viên'],
    'reviews' => ['instructor.reviews.index', 'Đánh giá'],
    'revenue' => ['instructor.revenue.index', 'Báo cáo doanh thu'],
    'payouts' => ['instructor.payouts.index', 'Số dư & chi trả'],
    'profile' => ['instructor.profile.edit', 'Cài đặt tài khoản'],
]);

test('placeholder instructor sections enforce rollout flag authentication and instructor access', function (): void {
    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.dashboard'))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.dashboard'))->assertUnauthorized();

    $student = User::factory()->create();
    $this->actingAs($student)->get(route('instructor.dashboard'))->assertForbidden();

    $lockedInstructor = User::factory()->instructor()->locked()->create();
    $this->actingAs($lockedInstructor)->get(route('instructor.dashboard'))->assertForbidden();
});
