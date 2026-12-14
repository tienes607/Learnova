<?php

use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentCategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\EnrollmentCoursesTableWidget;
use App\Filament\Widgets\EnrollmentStatsOverview;
use App\Filament\Widgets\PopularCoursesChartWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\travelTo;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the enrollment report with the recent thirty day default', function (): void {
    travelTo('2026-11-30 12:00:00');
    Livewire::withoutLazyLoading();
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get('/admin/enrollments')
        ->assertOk()
        ->assertSee('Thống kê ghi danh')
        ->assertSee('Áp dụng bộ lọc 30 ngày gần nhất.')
        ->assertSee('Khoảng thời gian')
        ->assertSee('7 ngày')
        ->assertSee('Danh mục')
        ->assertSee('Xóa bộ lọc')
        ->assertSee('01/11/2026 – 30/11/2026')
        ->assertSeeInOrder([
            'Khoảng thời gian',
            'Tổng số lượt ghi danh',
            'Học viên tham gia',
            'Khóa học có ghi danh',
            'Trung bình mỗi ngày',
            'Xu hướng ghi danh theo thời gian',
            'Mỗi tài khoản ghi danh một khóa học được tính một lượt.',
            'Cơ cấu ghi danh theo danh mục',
            'Khóa học được quan tâm nhất',
            'Chi tiết ghi danh theo khóa học',
        ]);
});

test('students cannot view the enrollment report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/enrollments')
        ->assertForbidden();
});

test('enrollment report counts each enrollment once inside the selected dates', function (): void {
    $enrollmentInRange = modelFixture('Enrollment')['root'];
    $enrollmentOutOfRange = modelFixture('Enrollment')['root'];

    DB::table('enrollments')->where('id', $enrollmentInRange->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $enrollmentOutOfRange->id)->update([
        'enrolled_at' => '2026-11-19 08:00:00.000000',
    ]);

    $widget = new class extends EnrollmentStatsOverview
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $stats = $widget->exposedStats();

    expect($stats[0]->getValue())->toBe('1');
    expect($stats[1]->getValue())->toBe('1');
    expect($stats[2]->getValue())->toBe('1');
    expect($stats[3]->getValue())->toBe('0,5');
});

test('a leap day with two course signups by one learner counts both enrollments and one learner', function (): void {
    $learner = User::factory()->create();
    $category = Category::factory()->create();
    foreach (['2040-02-28 23:59:59', '2040-02-29 00:00:00', '2040-02-29 23:59:59', '2040-03-01 00:00:00'] as $timestamp) {
        $course = Course::factory()->for($category)->create();
        $course->enrollments()->forceCreate(['user_id' => $learner->id, 'enrolled_at' => $timestamp]);
    }

    Livewire::actingAs(User::factory()->admin()->create())->withoutLazyLoading()
        ->test(EnrollmentStatsOverview::class, ['pageFilters' => [
            'startDate' => '2040-02-29', 'endDate' => '2040-02-29', 'categoryId' => $category->id,
        ]])
        ->assertSeeTextInOrder([
            'Tổng số lượt ghi danh', '2', 'Tăng 100% so với kỳ trước',
            'Học viên tham gia', '1', 'Không đổi so với kỳ trước',
            'Khóa học có ghi danh', '2', 'Trung bình mỗi ngày', '2,0',
        ]);
});

test('reports include the final microsecond of the selected day but exclude midnight of the next day', function (): void {
    $grant = modelFixture('EnrollmentGrant')['root'];
    $enrollment = $grant->enrollment;
    $enrollment->forceFill(['enrolled_at' => '2040-02-29 23:59:59.999999'])->save();
    $enrollment->course->enrollments()->forceCreate([
        'user_id' => User::factory()->create()->id,
        'enrolled_at' => '2040-03-01 00:00:00',
    ]);
    $filters = ['pageFilters' => [
        'startDate' => '2040-02-29', 'endDate' => '2040-02-29', 'categoryId' => $enrollment->course->category_id,
    ]];
    $this->actingAs(User::factory()->admin()->create());
    Livewire::withoutLazyLoading();

    Livewire::test(EnrollmentStatsOverview::class, $filters)
        ->assertSeeTextInOrder(['Tổng số lượt ghi danh', '1', 'Học viên tham gia', '1']);
    Livewire::test(EnrollmentCoursesTableWidget::class, $filters)
        ->assertTableColumnStateSet('enrollments_count', 1, $enrollment->course);
    Livewire::test(EnrollmentCategoryDistributionWidget::class, $filters)->assertSee('1 lượt (100,0%)');
    Livewire::test(EnrollmentChartWidget::class, $filters)->assertDontSee('Chưa có lượt ghi danh trong kỳ');
});

test('enrollment report compares totals with the immediately preceding period', function (): void {
    $currentEnrollment = modelFixture('Enrollment')['root'];
    $previousEnrollmentOne = modelFixture('Enrollment')['root'];
    $previousEnrollmentTwo = modelFixture('Enrollment')['root'];

    DB::table('enrollments')->where('id', $currentEnrollment->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $previousEnrollmentOne->id)->update([
        'enrolled_at' => '2026-11-18 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $previousEnrollmentTwo->id)->update([
        'enrolled_at' => '2026-11-19 08:00:00.000000',
    ]);

    $widget = new class extends EnrollmentStatsOverview
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
    ];

    $stats = $widget->exposedStats();

    expect($stats[0]->getDescription())->toBe('Giảm 50% so với kỳ trước');
});

test('enrollment report applies quick date presets to all summary metrics', function (): void {
    travelTo('2026-11-30 12:00:00');

    $enrollmentInRange = modelFixture('Enrollment')['root'];
    $enrollmentOutOfRange = modelFixture('Enrollment')['root'];
    DB::table('enrollments')->where('id', $enrollmentInRange->id)->update([
        'enrolled_at' => '2026-11-29 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $enrollmentOutOfRange->id)->update([
        'enrolled_at' => '2026-11-22 08:00:00.000000',
    ]);

    $widget = new class extends EnrollmentStatsOverview
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };
    $widget->pageFilters = ['period' => '7_days'];

    $stats = $widget->exposedStats();

    expect($stats[0]->getValue())->toBe('1');
});

test('enrollment report ranks courses inside the selected quick period', function (): void {
    travelTo('2026-11-30 12:00:00');

    $recent = modelFixture('Enrollment')['root'];
    $older = modelFixture('Enrollment')['root'];
    DB::table('enrollments')->where('id', $recent->id)->update([
        'enrolled_at' => '2026-11-24 08:00:00.000000',
    ]);
    DB::table('enrollments')->where('id', $older->id)->update([
        'enrolled_at' => '2026-11-23 08:00:00.000000',
    ]);

    $widget = new class extends PopularCoursesChartWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = ['period' => '7_days'];

    $data = $widget->exposedData();

    expect($data['labels'])->toBe(['PHP căn bản']);
    expect($data['datasets'][0]['data'])->toBe([1]);
});

test('enrollment report shows category distribution for the selected period and category', function (): void {
    $fixture = modelFixture('EnrollmentGrant');
    $enrollment = $fixture['models']['Enrollment'];
    DB::table('enrollments')->where('id', $enrollment->id)->update([
        'enrolled_at' => '2026-11-21 08:00:00.000000',
    ]);

    $widget = new class extends CategoryDistributionWidget
    {
        public function exposedData(): array
        {
            return $this->getData();
        }
    };
    $widget->pageFilters = [
        'startDate' => '2026-11-20',
        'endDate' => '2026-11-21',
        'categoryId' => (string) $fixture['models']['Category']->id,
    ];

    $data = $widget->exposedData();

    expect($data['labels'])->toContain('Lập trình');
    expect($data['datasets'][0]['data'])->toBe([1]);
});

test('enrollment report page displays its summary and chart widgets', function (): void {
    $page = new EnrollmentManagement;

    expect(array_map(fn (string|WidgetConfiguration $widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget, $page->getWidgets()))
        ->toBe([
            EnrollmentStatsOverview::class,
            EnrollmentChartWidget::class,
            EnrollmentCategoryDistributionWidget::class,
            PopularCoursesChartWidget::class,
            EnrollmentCoursesTableWidget::class,
        ]);
});

test('enrollment category legend shows the counts and shares of published courses in the period', function (): void {
    travelTo('2026-11-30 12:00:00');
    $admin = User::factory()->create(['role' => 'admin']);
    $programming = modelFixture('EnrollmentGrant')['models'];
    $design = modelFixture('EnrollmentGrant')['models'];
    $older = modelFixture('EnrollmentGrant')['models'];
    $draft = modelFixture('Enrollment')['models'];
    $programming['Category']->forceFill(['name' => 'Lập trình <mới>'])->save();
    $design['Category']->forceFill(['name' => 'Thiết kế'])->save();
    $older['Category']->forceFill(['name' => 'Danh mục ngoài kỳ'])->save();
    $draft['Category']->forceFill(['name' => 'Danh mục khóa nháp'])->save();
    $older['Enrollment']->forceFill(['enrolled_at' => '2026-10-31 08:00:00'])->save();

    Enrollment::query()->forceCreate([
        'course_id' => $programming['Course']->id,
        'user_id' => $design['User']->id,
        'enrolled_at' => '2026-11-24 08:00:00',
    ]);

    Livewire::actingAs($admin)->withoutLazyLoading()->test(EnrollmentCategoryDistributionWidget::class)
        ->assertSeeInOrder(['Lập trình <mới>', '2 lượt (66,7%)', 'Thiết kế', '1 lượt (33,3%)'])
        ->assertDontSeeHtml('Lập trình <mới>')
        ->assertDontSee('Danh mục ngoài kỳ')
        ->assertDontSee('Danh mục khóa nháp');
});

test('enrollment course table filters counts and supports search and sorting', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);
    $instructor = User::factory()->instructor()->create(['name' => 'Giảng viên An']);
    $category = Category::factory()->create();
    $freeCourse = Course::factory()->for($category)->for($instructor, 'instructor')->free()->create(['title' => 'Laravel nhập môn']);
    $paidCourse = Course::factory()->for($category)->create(['title' => 'Thiết kế thực hành']);
    $outsideCategory = Course::factory()->create();
    $outsidePeriod = Course::factory()->for($category)->create();
    $student = User::factory()->create();
    $secondStudent = User::factory()->create();
    foreach ([
        [$freeCourse, $student, '2026-11-20 08:00:00'],
        [$freeCourse, $secondStudent, '2026-11-21 08:00:00'],
        [$paidCourse, $student, '2026-11-21 08:00:00'],
        [$paidCourse, $secondStudent, '2026-11-19 08:00:00'],
        [$outsideCategory, $student, '2026-11-21 08:00:00'],
        [$outsidePeriod, $student, '2026-11-22 08:00:00'],
    ] as [$course, $learner, $enrolledAt]) {
        Enrollment::query()->forceCreate([
            'course_id' => $course->id,
            'user_id' => $learner->id,
            'enrolled_at' => $enrolledAt,
        ]);
    }

    Livewire::actingAs($admin)->withoutLazyLoading()->test(EnrollmentCoursesTableWidget::class, [
        'pageFilters' => ['startDate' => '2026-11-20', 'endDate' => '2026-11-21', 'categoryId' => $category->id],
    ])
        ->assertCanSeeTableRecords([$freeCourse, $paidCourse], inOrder: true)
        ->assertCountTableRecords(2)
        ->assertTableColumnStateSet('enrollments_count', 2, $freeCourse)
        ->assertTableColumnStateSet('enrollments_count', 1, $paidCourse)
        ->sortTable('enrollments_count', 'asc')
        ->assertCanSeeTableRecords([$paidCourse, $freeCourse], inOrder: true)
        ->searchTable($instructor->name)
        ->assertCanSeeTableRecords([$freeCourse])
        ->assertCanNotSeeTableRecords([$paidCourse]);
});

test('students cannot mount the enrollment course table directly', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    Livewire::actingAs($student)->withoutLazyLoading()->test(EnrollmentCoursesTableWidget::class)
        ->assertForbidden();
});
