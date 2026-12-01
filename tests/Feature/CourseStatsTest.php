<?php

use App\Filament\Pages\CourseStats;
use App\Filament\Support\CourseReportMetrics;
use App\Filament\Widgets\CourseCategoryDistributionWidget;
use App\Filament\Widgets\CourseStatsOverview;
use App\Filament\Widgets\CourseStatsWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('admins can view the course report and its distribution charts', function (): void {
    Livewire::withoutLazyLoading();
    Course::query()->delete();
    $admin = User::factory()->admin()->create();
    $largerCategory = Category::factory()->create(['name' => 'Phát triển phần mềm']);
    $smallerCategory = Category::factory()->create(['name' => 'Kỹ năng số']);
    Course::factory()->count(3)->for($largerCategory)->create(['status' => 'draft']);
    Course::factory()->for($smallerCategory)->create(['status' => 'unpublished']);

    $this->actingAs($admin)
        ->get('/admin/reports/courses')
        ->assertOk()
        ->assertSeeTextInOrder([
            'Thống kê khóa học',
            'Tổng số khóa học',
            '4',
            'Đã xuất bản',
            '0',
            'Chờ duyệt',
            '0',
            'Nháp',
            '3',
            'Đã gỡ',
            '1',
            'Số khóa học theo trạng thái',
            'Nháp',
            '3 khóa (75,0%)',
            'Chờ duyệt',
            '0 khóa (0,0%)',
            'Đã gỡ',
            '1 khóa (25,0%)',
            'Số khóa học theo danh mục',
            'Phát triển phần mềm',
            '3 khóa (75,0%)',
            'Xem theo trạng thái',
            'Nháp',
            '3 khóa',
            'Đã gỡ',
            '0 khóa',
            'Kỹ năng số',
            '1 khóa (25,0%)',
            'Xem theo trạng thái',
            'Nháp',
            '0 khóa',
            'Đã gỡ',
            '1 khóa',
        ])
        ->assertDontSeeText(['FR-71', 'FIG.01', 'CHỈ SỐ 01', 'Dữ liệu thời gian thực']);
});

test('students cannot view the course report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/reports/courses')
        ->assertForbidden();
});

test('course report maps pending submissions to one status and counts courses by category', function (): void {
    $category = Category::factory()->create(['name' => 'Lập trình']);

    Course::factory()->create([
        'category_id' => $category->id,
        'status' => 'draft',
    ]);
    $publishedCourse = Course::factory()->create([
        'category_id' => $category->id,
        'status' => 'draft',
    ]);
    $unpublishedCourse = Course::factory()->create([
        'category_id' => $category->id,
        'status' => 'unpublished',
    ]);
    $pendingCourse = Course::factory()->create([
        'category_id' => $category->id,
        'status' => 'draft',
    ]);

    $publishCourse = static function (Course $course): void {
        $revision = CourseRevision::factory()->create(['course_id' => $course->id]);

        $course->forceFill([
            'status' => 'published',
            'published_revision_id' => $revision->id,
        ])->saveOrFail();
    };

    $publishCourse($publishedCourse);
    $publishCourse($pendingCourse);

    $pendingRevision = CourseRevision::factory()->create([
        'course_id' => $pendingCourse->id,
        'version_no' => 2,
    ]);
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $pendingCourse->id,
        'revision_id' => $pendingRevision->id,
        'submitted_by' => $pendingCourse->instructor_id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->saveOrFail();

    $deletedCourse = Course::factory()->create([
        'category_id' => $category->id,
        'status' => 'draft',
    ]);
    $deletedCourse->forceFill(['deleted_at' => now()])->saveOrFail();

    $metrics = app(CourseReportMetrics::class);

    expect($metrics->statusDistribution())->toBe([
        'labels' => ['Nháp', 'Chờ duyệt', 'Đã xuất bản', 'Đã gỡ'],
        'counts' => [1, 1, 1, 1],
    ]);
    expect($metrics->categoryDistribution())->toBe([
        'labels' => ['Lập trình'],
        'counts' => [4],
    ]);
    expect($metrics->categoryStatusBreakdown()[0]['statuses'])->toBe([
        'Nháp' => 1,
        'Chờ duyệt' => 1,
        'Đã xuất bản' => 1,
        'Đã gỡ' => 1,
    ]);
});

test('course report returns empty data when no active courses exist', function (): void {
    Livewire::withoutLazyLoading();
    Course::query()->delete();
    $admin = User::factory()->admin()->create();

    $statusWidget = new class extends CourseStatsWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $categoryWidget = new class extends CourseCategoryDistributionWidget
    {
        public function exposedData(): array
        {
            return $this->getViewData()['items'];
        }
    };

    $page = new CourseStats;

    expect($statusWidget->exposedData())->toBe([])
        ->and($categoryWidget->exposedData())->toBe([])
        ->and($page->getWidgets())->toBe([
            CourseStatsOverview::class,
            CourseStatsWidget::class,
            CourseCategoryDistributionWidget::class,
        ]);

    $this->actingAs($admin)
        ->get('/admin/reports/courses')
        ->assertSeeText('Dữ liệu khóa học trống.')
        ->assertDontSeeText('0 khóa (0,0%)');
});
