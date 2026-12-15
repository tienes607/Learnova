<?php

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true]);
});

test('course statistics only show courses owned by the signed-in instructor', function (): void {
    $models = modelFixture('Review')['models'];
    $instructor = $models['Instructor'];
    $otherCourse = Course::factory()->create(['title' => 'Khóa học của giảng viên khác']);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.statistics'))
        ->assertOk()
        ->assertSee('Thống kê khóa học')
        ->assertSee($models['Course']->title)
        ->assertSee('5,0 / 5')
        ->assertDontSee($otherCourse->title);
});

test('student report counts active enrollments and does not expose another instructors learners', function (): void {
    $models = modelFixture('EnrollmentGrant')['models'];
    $instructor = $models['Instructor'];
    $other = modelFixture('EnrollmentGrant')['models'];

    $this->actingAs($instructor)
        ->get(route('instructor.students.index'))
        ->assertOk()
        ->assertSee('Học viên duy nhất')
        ->assertSee('Tổng lượt ghi danh')
        ->assertSee($models['User']->email)
        ->assertDontSee($other['User']->email);
});

test('revenue report uses verified transactions belonging to the signed-in instructor', function (): void {
    $models = modelFixture('RevenueAllocation')['models'];
    $instructor = $models['Instructor'];

    $this->actingAs($instructor)
        ->get(route('instructor.revenue.index', ['start_date' => '2026-11-18', 'end_date' => '2026-11-18']))
        ->assertOk()
        ->assertSee('Báo cáo doanh thu')
        ->assertSee('Thanh toán đã xác minh')
        ->assertSee('5 ₫')
        ->assertSee('4 ₫')
        ->assertSee($models['Course']->title);
});

test('revenue report includes the instructors verified adjustment details', function (): void {
    $models = modelFixture('FinancialAdjustment')['models'];
    $models['FinancialAdjustment']->forceFill([
        'kind' => 'manual',
        'instructor_delta' => '-1.00',
        'basis_delta' => '-1.00',
        'reason' => 'Điều chỉnh kiểm thử',
        'effective_at' => '2026-11-18 00:00:00.000000',
    ])->saveOrFail();

    $this->actingAs($models['Instructor'])
        ->get(route('instructor.revenue.index', ['start_date' => '2026-11-18', 'end_date' => '2026-11-18']))
        ->assertOk()
        ->assertSee('Điều chỉnh kiểm thử')
        ->assertSee('-1 ₫');
});

test('revenue report rejects an invalid date range', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->get(route('instructor.revenue.index', ['start_date' => '2026-12-20', 'end_date' => '2026-12-01']))
        ->assertRedirect()
        ->assertSessionHasErrors('end_date');
});

test('report pages enforce active instructor access', function (): void {
    $student = User::factory()->create();

    foreach ([
        route('instructor.courses.statistics'),
        route('instructor.students.index'),
        route('instructor.revenue.index'),
    ] as $url) {
        $this->actingAs($student)->get($url)->assertForbidden();
    }
});
