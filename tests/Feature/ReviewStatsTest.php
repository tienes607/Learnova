<?php

use App\Filament\Pages\ReviewStats;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Widgets\FiveStarCoursesWidget;
use App\Filament\Widgets\LowRatedCoursesWidget;
use App\Filament\Widgets\ReviewStatsWidget;
use App\Filament\Widgets\ReviewTrendChartWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use App\Services\ReviewStatsMetrics;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('admins can view the review report and its rating distribution', function (): void {
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
    Livewire::withoutLazyLoading();
    $admin = User::factory()->admin()->create();

    foreach ([1, 5, 5] as $rating) {
        $review = modelFixture('Review')['root'];
        $review->rating = $rating;
        $review->saveOrFail();
    }

    $this->actingAs($admin)
        ->get('/admin/reports/reviews')
        ->assertSee('Thống kê đánh giá')
        ->assertSee('Tổng số đánh giá')
        ->assertSee('Điểm đánh giá trung bình')
        ->assertSeeTextInOrder([
            'Đánh giá 1–2 sao', '1 lượt', '33,3% tổng số đánh giá',
            'Đánh giá 5 sao', '2 lượt', '66,7% tổng số đánh giá',
        ])
        ->assertSee('Lượt đánh giá theo thời gian')
        ->assertSee('02/11/2026 – 01/12/2026')
        ->assertSee('Xem tất cả đánh giá')
        ->assertSee('href="'.ReviewResource::getUrl(panel: 'admin').'"', false)
        ->assertSeeTextInOrder([
            'Phân bổ theo số sao',
            '5 sao', '2 lượt (66,7%)',
            '4 sao', '0 lượt (0,0%)',
            '3 sao', '0 lượt (0,0%)',
            '2 sao', '0 lượt (0,0%)',
            '1 sao', '1 lượt (33,3%)',
        ])
        ->assertDontSeeText('Chưa có dữ liệu đánh giá.');
});

test('students cannot view the review report', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/reports/reviews')
        ->assertForbidden();
});

test('review report counts reviews and rounds the average rating to one decimal place', function (): void {
    foreach ([4, 5, 5] as $rating) {
        $review = modelFixture('Review')['root'];
        $review->rating = $rating;
        $review->saveOrFail();
    }

    $widget = new class extends ReviewStatsWidget
    {
        /**
         * @return array<Stat>
         */
        public function exposedStats(): array
        {
            return $this->getStats();
        }
    };

    $stats = $widget->exposedStats();

    expect(strip_tags((string) $stats[0]->getValue()))->toBe('3 lượt')
        ->and(strip_tags((string) $stats[1]->getValue()))->toBe('4,7 / 5 sao');
});

test('review report displays zero and a message when no reviews exist', function (): void {
    Livewire::withoutLazyLoading();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/reports/reviews')
        ->assertSeeText('0 lượt')
        ->assertSeeText('0,0 / 5 sao')
        ->assertSeeTextInOrder(['Đánh giá 5 sao', '0 lượt', 'Chưa có dữ liệu đánh giá.'])
        ->assertDontSeeText('% tổng số đánh giá')
        ->assertSeeText('Chưa có đánh giá trong khoảng thời gian này.')
        ->assertSeeTextInOrder([
            'Khóa học có nhiều đánh giá 5 sao nhất',
            'Chưa có khóa học nào có đánh giá 5 sao trong phạm vi này.',
            'Khóa học có nhiều đánh giá 1–2 sao nhất',
            'Chưa có khóa học nào có đánh giá 1–2 sao trong phạm vi này.',
        ])
        ->assertDontSeeText('Phân bổ theo số sao');

    expect((new ReviewStats)->getWidgets())->toBe([ReviewStatsWidget::class, ReviewTrendChartWidget::class, FiveStarCoursesWidget::class, LowRatedCoursesWidget::class]);
});

test('courses are ranked by five-star review count within the selected dates and category', function (): void {
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
    $this->actingAs(User::factory()->admin()->create());
    $category = Category::factory()->create();
    [$runnerUp, $leader, $fourStarsOnly] = Course::factory()->for($category)->count(3)->create();
    $outsideCategory = Course::factory()->create();

    foreach ([
        [$runnerUp, ['rating' => 5]],
        [$leader, ['rating' => 5]],
        [$leader, ['rating' => 5, 'status' => 'hidden']],
        [$runnerUp, ['rating' => 5, 'created_at' => now()->subDay()]],
        [$runnerUp, ['rating' => 5, 'status' => 'deleted', 'deleted_at' => now()]],
        [$fourStarsOnly, ['rating' => 4]],
        [$outsideCategory, ['rating' => 5]],
    ] as [$course, $review]) {
        $enrollment = $course->enrollments()->forceCreate([
            'user_id' => User::factory()->create()->id,
            'enrolled_at' => now()->subWeek(),
        ]);
        $enrollment->review()->forceCreate($review);
    }

    Livewire::withoutLazyLoading()->test(FiveStarCoursesWidget::class, ['pageFilters' => [
        'startDate' => '2026-12-01', 'endDate' => '2026-12-01', 'categoryId' => $category->id,
    ]])
        ->assertCanSeeTableRecords([$leader, $runnerUp], inOrder: true)
        ->assertTableColumnStateSet('five_star_count', 2, $leader)
        ->assertTableColumnStateSet('five_star_count', 1, $runnerUp)
        ->assertCanNotSeeTableRecords([$fourStarsOnly, $outsideCategory]);
});

test('each course ranking links to the reviews counted under the active filters', function (string $route, string $ratingLabel, int $firstRating, int $secondRating): void {
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
    Livewire::withoutLazyLoading();
    $admin = User::factory()->admin()->create();
    $runnerUp = modelFixture('Review');
    $leader = modelFixture('Review');
    $outsideCategory = modelFixture('Review');
    $leaderCourse = $leader['models']['Course'];
    $categoryId = $leader['models']['Category']->id;

    $runnerUp['models']['Course']->forceFill(['title' => 'Khóa học Git', 'category_id' => $categoryId])->saveOrFail();
    $leaderCourse->forceFill(['title' => 'Khóa học Laravel'])->saveOrFail();
    $outsideCategory['models']['Course']->forceFill(['title' => 'Khóa ngoài danh mục'])->saveOrFail();

    $runnerUp['root']->forceFill(['rating' => $firstRating, 'created_at' => '2026-11-19 12:00:00', 'comment' => 'Ý kiến khóa khác'])->saveOrFail();
    $leader['root']->forceFill(['rating' => $secondRating, 'created_at' => '2026-11-20 23:59:59.999999', 'comment' => 'Ý kiến cuối ngày'])->saveOrFail();
    $outsideCategory['root']->forceFill(['rating' => $secondRating, 'created_at' => '2026-11-19 12:00:00'])->saveOrFail();

    foreach ([
        ['rating' => $firstRating, 'created_at' => '2026-11-18 00:00:00', 'comment' => 'Ý kiến đã ẩn', 'status' => 'hidden'],
        ['rating' => $firstRating, 'created_at' => '2026-11-21 00:00:00', 'comment' => 'Ý kiến ngoài khoảng ngày'],
        ['rating' => 4, 'created_at' => '2026-11-19 12:00:00', 'comment' => 'Ý kiến bốn sao'],
        ['rating' => $secondRating, 'created_at' => '2026-11-19 12:00:00', 'comment' => 'Ý kiến đã gỡ', 'status' => 'deleted', 'deleted_at' => now()],
    ] as $attributes) {
        $enrollment = $leaderCourse->enrollments()->forceCreate([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'enrolled_at' => '2026-11-17 00:00:00',
        ]);
        $enrollment->review()->forceCreate($attributes);
    }

    $filters = ['startDate' => '2026-11-18', 'endDate' => '2026-11-20', 'categoryId' => $categoryId];
    $reportUrl = ReviewStats::getUrl(['filters' => $filters], panel: 'admin');
    $courseReviewsUrl = ReviewResource::getUrl($route, [
        'course' => $leaderCourse->id,
        'reviewFilters' => $filters,
    ], panel: 'admin');
    $runnerUpUrl = ReviewResource::getUrl($route, [
        'course' => $runnerUp['models']['Course']->id,
        'reviewFilters' => $filters,
    ], panel: 'admin');

    $this->actingAs($admin)
        ->get($reportUrl)
        ->assertOk()
        ->assertSeeTextInOrder(["Khóa học có nhiều đánh giá {$ratingLabel} nhất", 'Khóa học Laravel', '2', 'Khóa học Git', '1'])
        ->assertDontSeeText('Khóa ngoài danh mục')
        ->assertSee('href="'.e($runnerUpUrl).'"', false)
        ->assertSee('href="'.e($courseReviewsUrl).'"', false);

    $this->get($courseReviewsUrl)
        ->assertOk()
        ->assertSeeHtml('data-panel-back')
        ->assertSeeTextInOrder(["Đánh giá {$ratingLabel}", 'Khóa học Laravel', 'Ý kiến cuối ngày', 'Ý kiến đã ẩn'])
        ->assertDontSeeText(['Ý kiến ngoài khoảng ngày', 'Ý kiến bốn sao', 'Ý kiến đã gỡ', 'Ý kiến khóa khác'])
        ->assertSee('href="'.e($reportUrl).'"', false);

    $this->actingAs(User::factory()->create(['role' => 'student']))->get($courseReviewsUrl)->assertForbidden();
})->with([
    'low ratings' => ['course-low-ratings', '1–2 sao', 1, 2],
    'five stars' => ['course-five-star-reviews', '5 sao', 5, 5],
]);

test('quick review periods fill only the dates and retain the category', function (string $action, ?string $start, ?string $end): void {
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
    $this->actingAs(User::factory()->admin()->create());
    $category = Category::factory()->create();

    Livewire::withQueryParams(['filters' => [
        'startDate' => '2026-08-10',
        'endDate' => '2026-08-20',
        'categoryId' => $category->id,
    ]])
        ->test(ReviewStats::class)
        ->callAction(TestAction::make($action)->schemaComponent('quickPeriods', schema: 'filtersForm'))
        ->assertSet('filters.startDate', $start)
        ->assertSet('filters.endDate', $end)
        ->assertSet('filters.categoryId', $category->id);
})->with([
    'all time' => ['allTime', null, null],
    'today' => ['today', '2026-12-01', '2026-12-01'],
    'last seven days' => ['lastSevenDays', '2026-11-25', '2026-12-01'],
    'last thirty days' => ['lastThirtyDays', '2026-11-02', '2026-12-01'],
    'last three months' => ['lastThreeMonths', '2026-09-03', '2026-12-01'],
    'current quarter' => ['thisQuarter', '2026-10-01', '2026-12-01'],
    'last twelve months' => ['lastTwelveMonths', '2025-12-02', '2026-12-01'],
    'current year' => ['thisYear', '2026-01-01', '2026-12-01'],
]);

test('review filters scope all metrics and count the entire last day', function (): void {
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
    Livewire::withoutLazyLoading();
    $admin = User::factory()->admin()->create();
    $matching = modelFixture('Review');
    $outsidePeriod = modelFixture('Review');
    $outsideCategory = modelFixture('Review');
    $categoryId = $matching['models']['Category']->id;

    $matching['root']->forceFill(['rating' => 2, 'created_at' => '2026-11-20 23:59:59.999999'])->saveOrFail();
    $outsidePeriod['models']['Course']->forceFill(['category_id' => $categoryId])->saveOrFail();
    $outsidePeriod['root']->forceFill(['created_at' => '2026-11-21 00:00:00.000000'])->saveOrFail();
    $outsideCategory['root']->forceFill(['created_at' => '2026-11-19 12:00:00.000000'])->saveOrFail();

    $this->actingAs($admin)
        ->get(ReviewStats::getUrl(['filters' => [
            'startDate' => '2026-11-18',
            'endDate' => '2026-11-20',
            'categoryId' => $categoryId,
        ]], panel: 'admin'))
        ->assertSeeText('2,0 / 5 sao')
        ->assertSeeTextInOrder([
            'Đánh giá 1–2 sao', '1 lượt', '100,0% tổng số đánh giá',
            'Đánh giá 5 sao', '0 lượt', '0,0% tổng số đánh giá',
        ])
        ->assertSeeTextInOrder(['2 sao', '1 lượt (100,0%)'])
        ->assertSeeText('18/11/2026 – 20/11/2026')
        ->assertSeeText('18/11 có 0 lượt đánh giá. 19/11 có 0 lượt đánh giá. 20/11 có 1 lượt đánh giá');
});

test('review filters can be cleared after producing no results', function (): void {
    Livewire::withoutLazyLoading();
    $this->actingAs(User::factory()->admin()->create());
    $review = modelFixture('Review')['root'];
    $review->forceFill(['created_at' => '2026-11-18 12:00:00.000000'])->saveOrFail();

    Livewire::withQueryParams(['filters' => ['startDate' => '2026-11-19']])
        ->test(ReviewStats::class)
        ->assertSee('Chưa có đánh giá phù hợp với bộ lọc.')
        ->call('clearFilters')
        ->assertSet('filters.startDate', null)
        ->assertSet('filters.endDate', null)
        ->assertSet('filters.categoryId', null);

    expect(session()->has((new ReviewStats)->getFiltersSessionKey()))->toBeFalse();
});

test('the all time review chart starts with the first matching review even before the last thirty days', function (): void {
    $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
    $review = modelFixture('Review')['root'];
    $review->forceFill(['created_at' => '2026-02-04 12:00:00'])->saveOrFail();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test(ReviewStats::class)
        ->callAction(TestAction::make('allTime')->schemaComponent('quickPeriods', schema: 'filtersForm'));

    Livewire::withoutLazyLoading()->test(ReviewTrendChartWidget::class, ['pageFilters' => $page->get('filters')])
        ->assertSeeText('04/02/2026 – 01/12/2026')
        ->assertSeeText('02/2026 có 1 lượt đánh giá');
});

test('a reversed review date range displays guidance', function (): void {
    Livewire::withoutLazyLoading();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(ReviewStats::getUrl(['filters' => ['startDate' => '2026-11-20', 'endDate' => '2026-11-18']], panel: 'admin'))
        ->assertSeeText('Chưa có đánh giá phù hợp với bộ lọc.')
        ->assertSeeText('Ngày bắt đầu phải trước hoặc trùng ngày kết thúc.');
});

test('long review trends group counts by calendar period', function (string $start, string $end, string $label): void {
    $review = modelFixture('Review')['root'];
    $review->forceFill(['created_at' => '2026-01-01 12:00:00.000000'])->saveOrFail();

    $series = app(ReviewStatsMetrics::class)->trend(Carbon::parse($start), Carbon::parse($end)->endOfDay());

    expect(array_values(array_filter($series, fn (array $point): bool => $point['count'] > 0)))
        ->toBe([['label' => $label, 'count' => 1]]);
})->with([
    'ISO week spanning two calendar years' => ['2025-12-29', '2026-02-28', '29/12/2025'],
    'calendar month' => ['2025-12-01', '2026-07-01', '01/2026'],
    'calendar year' => ['2023-01-01', '2026-07-01', '2026'],
]);
