<?php

use App\Filament\Resources\ReviewReports\Pages\ListReviewReports;
use App\Filament\Resources\ReviewReports\Pages\ViewReviewReport;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Widgets\AlertsWidget;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use App\Notifications\DecisionNotification;
use App\Services\ResolveReviewReport;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('review list action menus are anchored in their responsive table', function (string $page, string $model): void {
    $record = modelFixture($model)['root'];

    $component = Livewire::actingAs(User::factory()->admin()->create())->test($page)
        ->assertCanSeeTableRecords([$record]);

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$component->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $menus = (new DOMXPath($document))->query('//*[contains(@class, "contain-layout")]//tr//*[@x-data="filamentDropdown"]/*[@x-ref="panel"]');
    expect($menus->length)->toBeGreaterThan(0);
})->with([
    [ListReviews::class, 'Review'],
    [ListReviewReports::class, 'ReviewReport'],
]);

test('the review list displays the full escaped text of a long comment', function (): void {
    $review = modelFixture('Review')['root'];
    $comment = str_repeat('Bài học rất chi tiết. ', 6).'<b>Hết nhận xét</b>';
    $review->forceFill(['comment' => $comment])->save();

    Livewire::actingAs(User::factory()->admin()->create())->test(ListReviews::class)
        ->assertSee($comment)->assertDontSee('<b>Hết nhận xét</b>', false);
});

test('admins can view the rating and content on the review details page', function (): void {
    $admin = User::factory()->admin()->create();
    $review = modelFixture('Review')['root'];

    $this->actingAs($admin)
        ->get(route('filament.admin.resources.reviews.view', ['record' => $review]))
        ->assertOk()
        ->assertSeeText('⭐⭐⭐⭐⭐ (5/5)')
        ->assertSeeText('Dễ hiểu')
        ->assertSeeText('PHP căn bản');
});

test('admins can view the reason and reported review on the review report details page', function (): void {
    $admin = User::factory()->admin()->create();
    $report = modelFixture('ReviewReport')['root'];

    $this->actingAs($admin)
        ->get(route('filament.admin.resources.review-reports.view', ['record' => $report]))
        ->assertOk()
        ->assertSeeTextInOrder([
            'Thông tin báo cáo',
            'Đề nghị kiểm tra',
            'Đánh giá bị báo cáo',
            'Dễ hiểu',
            'Người báo cáo',
            'Người xử lý',
        ]);
});

test('admins can combine and clear course, rating and status filters on reports including removed reviews', function (): void {
    $fixture = modelFixture('ReviewReport');
    $course = $fixture['models']['Course'];
    $reported = $fixture['root'];
    $otherCourse = modelFixture('ReviewReport')['root'];
    $enrollment = $course->enrollments()->forceCreate(['user_id' => User::factory()->create()->id, 'enrolled_at' => now()]);
    $oneStar = $enrollment->review()->forceCreate(['rating' => 1]);
    $otherRating = $oneStar->reports()->forceCreate(['user_id' => $reported->user_id, 'reason' => 'Sai thông tin']);
    $fixture['models']['Review']->forceFill(['status' => 'deleted', 'deleted_at' => now()])->saveOrFail();
    $course->delete();

    Livewire::actingAs(User::factory()->admin()->create())->test(ListReviewReports::class)
        ->filterTable('course', $course)
        ->assertCanSeeTableRecords([$reported, $otherRating])
        ->assertCanNotSeeTableRecords([$otherCourse])
        ->filterTable('rating', 5)
        ->assertCanSeeTableRecords([$reported])
        ->assertCanNotSeeTableRecords([$otherCourse, $otherRating])
        ->set('activeTab', 'dismissed')
        ->assertSee('Không tìm thấy báo cáo vi phạm')
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$reported])
        ->assertCanNotSeeTableRecords([$otherCourse, $otherRating])
        ->resetTableFilters()
        ->assertCanSeeTableRecords([$reported, $otherCourse, $otherRating])
        ->searchTable('Sai thông tin')
        ->assertCanSeeTableRecords([$otherRating])
        ->assertCanNotSeeTableRecords([$reported, $otherCourse]);
});

test('admins can switch between review status tabs including removed reviews', function (): void {
    $published = modelFixture('Review')['root'];
    $hidden = modelFixture('Review')['root'];
    $hidden->forceFill(['status' => 'hidden'])->saveOrFail();
    $removed = modelFixture('Review')['root'];
    $admin = User::factory()->admin()->create();
    $removed->removeForViolation($admin);

    Livewire::actingAs($admin)->test(ListReviews::class)
        ->assertSet('activeTab', 'all')
        ->assertSeeTextInOrder(['Tất cả', 'Hiển thị', 'Đã ẩn', 'Đã gỡ'])
        ->set('activeTab', 'hidden')
        ->assertCanSeeTableRecords([$hidden])
        ->assertCanNotSeeTableRecords([$published, $removed])
        ->set('activeTab', 'deleted')
        ->assertCanSeeTableRecords([$removed])
        ->assertCanNotSeeTableRecords([$published, $hidden])
        ->set('activeTab', 'published')
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$hidden, $removed])
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$published, $hidden, $removed]);
});

test('admins can switch between pending, resolved and dismissed report tabs', function (): void {
    $admin = User::factory()->admin()->create();
    $pending = modelFixture('ReviewReport')['root'];
    $resolved = modelFixture('ReviewReport')['root'];
    $dismissed = modelFixture('ReviewReport')['root'];
    $moderation = app(ResolveReviewReport::class);
    $moderation->handle($resolved, $admin, 'Đã gỡ đánh giá.', true);
    $moderation->handle($dismissed, $admin, 'Bỏ qua báo cáo.', false);

    Livewire::actingAs($admin)->test(ListReviewReports::class)
        ->assertSet('activeTab', 'all')
        ->assertSeeTextInOrder(['Tất cả', 'Chờ xử lý', 'Đã xử lý', 'Bỏ qua'])
        ->set('activeTab', 'pending')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$resolved, $dismissed])
        ->set('activeTab', 'resolved')
        ->assertCanSeeTableRecords([$resolved])
        ->assertCanNotSeeTableRecords([$pending, $dismissed])
        ->set('activeTab', 'dismissed')
        ->assertCanSeeTableRecords([$dismissed])
        ->assertCanNotSeeTableRecords([$pending, $resolved])
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$pending, $resolved, $dismissed]);
});

test('bookmarked review status filters open the corresponding tab', function (string $page, string $status): void {
    Livewire::actingAs(User::factory()->admin()->create())
        ->withQueryParams(['filters' => ['status' => ['value' => $status]]])
        ->test($page)
        ->assertSet('activeTab', $status);
})->with([
    [ListReviews::class, 'hidden'],
    [ListReviewReports::class, 'pending'],
]);

test('removing a reported review from the list records the decision and preserves its content for inspection', function (): void {
    $admin = User::factory()->admin()->create();
    $report = modelFixture('ReviewReport')['root'];
    $other = $report->review->reports()->forceCreate(['user_id' => $admin->id, 'reason' => 'Spam']);
    Notification::fake();
    $action = TestAction::make('resolve_remove')->table($report);

    Livewire::actingAs($admin)->test(ListReviewReports::class)
        ->callAction($action, data: ['resolution' => ''])
        ->assertHasFormErrors(['resolution' => 'required']);
    expect($report->fresh()->status)->toBe('pending');

    Livewire::test(ListReviewReports::class)
        ->callAction($action, data: ['resolution' => 'Đã xác minh nội dung vi phạm.'])
        ->assertHasNoFormErrors();

    $report->refresh();
    expect($report->status)->toBe('resolved')
        ->and($report->resolved_by)->toBe($admin->id)
        ->and($report->resolved_at)->not->toBeNull()
        ->and($report->review->trashed())->toBeTrue();

    Notification::assertSentToTimes($report->reporter, DecisionNotification::class, 1);
    Notification::assertSentToTimes($other->reporter, DecisionNotification::class, 1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'review.removed', 'review_id' => $report->review_id,
        'actor_id' => $admin->id, 'reason' => 'Đã xác minh nội dung vi phạm.']);
    $this->assertDatabaseHas('review_reports', [
        'id' => $other->id, 'status' => 'resolved', 'resolved_by' => $admin->id,
        'resolution' => 'Tự động đóng vì quản trị viên đã gỡ đánh giá.',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'review.report.resolved', 'report_id' => $report->id, 'actor_id' => $admin->id,
    ]);

    $this->get(route('filament.admin.resources.review-reports.view', $report))
        ->assertSeeText('Đã xác minh nội dung vi phạm.')
        ->assertSeeText('PHP căn bản')
        ->assertSeeText('Dễ hiểu');
});

test('dismissing a report on its details page records the decision and keeps the review', function (): void {
    $admin = User::factory()->admin()->create();
    $report = modelFixture('ReviewReport')['root'];
    $other = $report->review->reports()->forceCreate(['user_id' => $admin->id, 'reason' => 'Spam']);

    Livewire::actingAs($admin)->test(ViewReviewReport::class, ['record' => $report->id])
        ->callAction('dismiss')
        ->assertActionHidden('resolve_remove');

    $report->refresh();
    expect($report->status)->toBe('dismissed')
        ->and($report->resolved_by)->toBe($admin->id)
        ->and($report->resolved_at)->not->toBeNull()
        ->and($report->resolution)->toBe('Bỏ qua báo cáo.')
        ->and($report->review->status)->toBe('published');

    expect($other->refresh()->status)->toBe('pending');
});

test('a stale moderation decision cannot replace the first decision or change review visibility', function (bool $removed): void {
    $report = modelFixture('ReviewReport')['root'];
    $stale = $report->fresh();
    $firstAdmin = User::factory()->admin()->create();
    $secondAdmin = User::factory()->admin()->create();
    $moderation = app(ResolveReviewReport::class);
    $this->freezeSecond();
    $decisionTime = now();
    expect($moderation->handle($report, $firstAdmin, 'Kết luận ban đầu', $removed))->toBeTrue();

    $this->travel(1)->minute();
    expect($moderation->handle($stale, $secondAdmin, 'Kết luận đến sau', ! $removed))->toBeFalse();

    $this->assertDatabaseHas('review_reports', [
        'id' => $report->id, 'status' => $removed ? 'resolved' : 'dismissed',
        'resolved_by' => $firstAdmin->id, 'resolution' => 'Kết luận ban đầu', 'resolved_at' => $decisionTime,
    ]);
    expect($report->fresh()->review->trashed())->toBe($removed);
})->with(['removal first' => true, 'dismissal first' => false]);

test('reporting a review does not grant moderation rights', function (): void {
    $report = modelFixture('ReviewReport')['root'];
    $reporter = $report->reporter;

    expect(fn () => app(ResolveReviewReport::class)->handle($report, $reporter, 'Bỏ qua.', false))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $report->review->removeForViolation($reporter))
        ->toThrow(AuthorizationException::class);

    expect($report->refresh()->status)->toBe('pending');
    $this->assertNotSoftDeleted($report->review);
});

test('admins can verify an automatic closure after the reporter and author leave', function (): void {
    $review = modelFixture('Review')['root'];
    $author = $review->enrollment->learner;
    $reporter = User::factory()->create();
    $report = $review->reports()->forceCreate(['user_id' => $reporter->id, 'reason' => 'Spam']);
    $review->removeByAuthor($author);
    $author->delete();
    $reporter->delete();

    Livewire::actingAs(User::factory()->admin()->create())->test(ViewReviewReport::class, ['record' => $report->id])
        ->assertSeeText('Tự động đóng vì tác giả đã xóa đánh giá.')
        ->assertSeeText($reporter->email)
        ->assertSeeText($author->email)
        ->assertActionHidden('resolve_remove')
        ->assertActionHidden('dismiss');
});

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

    $learner->delete();
    $course->delete();

    $this->actingAs($admin)
        ->get(route('filament.admin.resources.reviews.index'))
        ->assertSeeHtml('<div class="fi-ta-cell-label">Nội dung</div>')
        ->assertSee('Tran Thi Hoc Vien')
        ->assertSee('Laravel Review Course');

    $this->get(route('filament.admin.resources.review-reports.index'))
        ->assertSeeHtml('<div class="fi-ta-cell-label">Lý do</div>')
        ->assertSeeText('Noi dung vi pham');
});

test('admins can filter all reviews by course and exact star rating together or separately', function (): void {
    $fiveStarReview = modelFixture('Review')['root'];
    $otherCourseReview = modelFixture('Review')['root'];
    $course = $fiveStarReview->enrollment->course;
    $enrollment = $course->enrollments()->forceCreate([
        'user_id' => User::factory()->create()->id,
        'enrolled_at' => now(),
    ]);
    $oneStarReview = $enrollment->review()->forceCreate(['rating' => 1]);
    $course->delete();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(ListReviews::class)
        ->filterTable('course', $course)
        ->assertCanSeeTableRecords([$oneStarReview, $fiveStarReview])
        ->assertCanNotSeeTableRecords([$otherCourseReview])
        ->filterTable('rating', 5)
        ->assertCanSeeTableRecords([$fiveStarReview])
        ->assertCanNotSeeTableRecords([$oneStarReview, $otherCourseReview])
        ->filterTable('rating', 3)
        ->assertCountTableRecords(0)
        ->filterTable('rating', 5)
        ->removeTableFilter('course')
        ->assertCanSeeTableRecords([$fiveStarReview, $otherCourseReview])
        ->assertCanNotSeeTableRecords([$oneStarReview])
        ->resetTableFilters()
        ->assertCanSeeTableRecords([$oneStarReview, $fiveStarReview, $otherCourseReview]);
});

test('reviews use a configured page size or fall back to the default', function (int|string $requestedPageSize, int $expectedPageSize) {
    $admin = User::factory()->admin()->create();

    $reviews = Livewire::actingAs($admin)->test(ListReviews::class);
    $reviews->set('tableRecordsPerPage', $requestedPageSize);

    expect($reviews->instance()->getTableRecords()->perPage())->toBe($expectedPageSize);
})->with([
    'valid page size' => [5, 5],
    'page size from the selector' => ['25', 25],
    'unconfigured page size' => [100, 10],
    'all records' => ['all', 10],
]);

test('removing a violation from the reviews page preserves history and excludes the review from public results', function (bool $details): void {
    $this->freezeSecond();
    $report = modelFixture('ReviewReport')['root'];
    $review = $report->review;
    $admin = User::factory()->admin()->create();
    Livewire::actingAs($admin);
    if ($details) {
        Livewire::test(ViewReview::class, ['record' => $review->id])->callAction('delete_review');
    } else {
        Livewire::test(ListReviews::class)->callAction(TestAction::make('delete_review')->table($review));
    }

    expect($review->fresh()->status)->toBe('deleted')
        ->and($review->fresh()->deleted_at)->not->toBeNull()
        ->and(Review::published()->whereKey($review)->exists())->toBeFalse();
    $this->assertDatabaseHas('review_reports', [
        'id' => $report->id, 'status' => 'resolved', 'resolved_by' => $admin->id, 'resolved_at' => now(),
        'resolution' => 'Tự động đóng vì quản trị viên đã gỡ đánh giá.',
    ]);
})->with([true, false]);
