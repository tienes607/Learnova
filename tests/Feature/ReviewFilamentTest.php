<?php

use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Widgets\AlertsWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('alerts widget and review filament pages resolve enrollment learner relationship', function () {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create([
        'name' => 'Tran Thi Hoc Vien',
        'email' => 'hocvien.review@learnova.test',
    ]);

    $category = Category::factory()->create();
    $course = Course::factory()->create([
        'instructor_id' => $admin->id,
        'category_id' => $category->id,
        'title' => 'Laravel Review Course',
        'status' => 'draft',
    ]);

    $revision = CourseRevision::factory()->for($course)->create([
        'title' => 'Laravel Review Course',
    ]);

    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
    ])->save();

    $enrollmentId = DB::table('enrollments')->insertGetId([
        'user_id' => $learner->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $enrollment = Enrollment::findOrFail($enrollmentId);

    $reviewId = DB::table('reviews')->insertGetId([
        'enrollment_id' => $enrollment->id,
        'rating' => 5,
        'comment' => 'Khoa hoc rat bo ich',
        'status' => 'published',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $review = Review::findOrFail($reviewId);

    $reportId = DB::table('review_reports')->insertGetId([
        'review_id' => $review->id,
        'user_id' => $admin->id,
        'reason' => 'Noi dung vi pham',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $report = ReviewReport::findOrFail($reportId);

    Livewire::withoutLazyLoading()
        ->actingAs($admin)
        ->test(AlertsWidget::class)
        ->assertOk()
        ->assertSee('Laravel Review Course')
        ->assertSee('Noi dung vi pham');

    Livewire::actingAs($admin)
        ->test(ListReviews::class)
        ->assertOk()
        ->assertSee('Tran Thi Hoc Vien');

    expect($review->fresh(['enrollment.learner'])->enrollment->learner->is($learner))->toBeTrue();
    expect($report->fresh(['review.enrollment.learner'])->review->enrollment->learner->is($learner))->toBeTrue();
});
