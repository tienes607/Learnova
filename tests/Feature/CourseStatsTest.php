<?php

use App\Filament\Pages\CourseStats;
use App\Filament\Support\CourseReportMetrics;
use App\Filament\Widgets\CourseCategoryDistributionWidget;
use App\Filament\Widgets\CourseCategoryStatusChartWidget;
use App\Filament\Widgets\CourseCreationChartWidget;
use App\Filament\Widgets\CourseStatsOverview;
use App\Filament\Widgets\CourseStatsWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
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
            'Danh mục có khóa học',
            '2',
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
            'Khóa học mới theo tháng',
            'So sánh trạng thái giữa các danh mục',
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

    $admin = User::factory()->admin()->create();
    Livewire::withoutLazyLoading();
    Course::factory()->create();
    $this->actingAs($admin)
        ->get('/admin/reports/courses?filters[categoryId]='.$category->id)
        ->assertOk()
        ->assertSeeTextInOrder(['Tổng số khóa học', '4', 'Đã xuất bản', '1', '25,0% tổng số khóa học'])
        ->assertSeeTextInOrder(['Danh mục có khóa học', '1', 'Số khóa học theo trạng thái'])
        ->assertSeeText('4 khóa (100,0%)');
});

test('course creation trend includes empty months and only counts current courses in the selected category', function (): void {
    $this->travelTo(now()->parse('2030-02-15 12:00:00'));
    $category = Category::factory()->create();
    $courses = Course::factory()->for($category);
    $courses->create(['created_at' => '2029-02-28 23:59:59']);
    $courses->create(['created_at' => '2029-03-01 00:00:00']);
    $courses->count(2)->create(['created_at' => '2030-02-15 12:00:00']);
    $courses->create(['created_at' => '2030-02-16 00:00:00']);
    $courses->create(['created_at' => '2029-07-01 00:00:00'])->delete();
    Course::factory()->create(['created_at' => '2029-07-01 00:00:00']);

    $widget = new class extends CourseCreationChartWidget
    {
        public function chartData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = ['categoryId' => $category->id];
    $chart = $widget->chartData();

    expect($chart['labels'][0])->toBe('03/2029')
        ->and($chart['labels'][11])->toBe('02/2030')
        ->and($chart['datasets'][0]['data'])->toBe([1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2]);

    $widget->pageFilters = ['categoryId' => $category->id, 'period' => 'all_time'];
    $allTime = $widget->chartData();
    expect($allTime['labels'][0])->toBe('02/2029')
        ->and(array_sum($allTime['datasets'][0]['data']))->toBe(4);
});

test('a quick course period narrows counts and creation trends within the selected category', function (): void {
    $this->travelTo(now()->parse('2030-02-03 12:00:00'));
    $category = Category::factory()->create();
    $courses = Course::factory()->for($category);
    $courses->create(['status' => 'draft', 'created_at' => '2030-01-27 23:59:59']);
    $courses->create(['status' => 'draft', 'created_at' => '2030-01-28 00:00:00']);
    $courses->create(['status' => 'unpublished', 'created_at' => '2030-02-03 23:59:59']);
    Course::factory()->create(['status' => 'draft', 'created_at' => '2030-02-01 00:00:00']);

    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->test(CourseStats::class)
        ->set('filters.categoryId', $category->id)
        ->callAction(TestAction::make('lastSevenDays')->schemaComponent('quickPeriods', schema: 'filtersForm'));

    $metrics = app(CourseReportMetrics::class);
    $filters = $page->get('filters');

    expect($metrics->statusDistribution($filters)['counts'])->toBe([1, 0, 0, 1])
        ->and($metrics->categoryStatusBreakdown($filters)[0]['count'])->toBe(2)
        ->and($metrics->monthlyCreations($filters))->toBe(['labels' => ['01/2030', '02/2030'], 'counts' => [1, 1]]);
});

test('category comparison ranks eight categories and shows the selected category on its own', function (): void {
    Course::query()->delete();
    $categories = Category::factory()->count(9)->sequence(
        fn ($sequence): array => ['name' => 'Danh mục '.($sequence->index + 1)],
    )->create();
    foreach ($categories as $category) {
        Course::factory()->for($category)->create();
    }
    Course::factory()->for($categories->last())->create(['status' => 'unpublished']);

    $widget = new class extends CourseCategoryStatusChartWidget
    {
        public function chartData(): array
        {
            return $this->getData();
        }
    };
    $comparison = $widget->chartData();
    expect($comparison['labels'])->toBe(['Danh mục 9', 'Danh mục 1', 'Danh mục 2', 'Danh mục 3', 'Danh mục 4', 'Danh mục 5', 'Danh mục 6', 'Danh mục 7']);
    $statuses = array_column($comparison['datasets'], 'data', 'label');
    expect($statuses['Đã gỡ'])->toBe([1, 0, 0, 0, 0, 0, 0, 0]);

    $widget->pageFilters = ['categoryId' => $categories[7]->id];
    expect($widget->chartData()['labels'])->toBe(['Danh mục 8']);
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
            CourseCreationChartWidget::class,
            CourseCategoryStatusChartWidget::class,
        ]);

    $this->actingAs($admin)
        ->get('/admin/reports/courses')
        ->assertSeeText('Dữ liệu khóa học trống.')
        ->assertSeeText('Chưa có khóa học mới trong 12 tháng gần nhất.')
        ->assertDontSeeText('0 khóa (0,0%)');
});
