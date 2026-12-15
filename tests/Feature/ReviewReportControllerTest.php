<?php

use App\Models\ReviewReport;
use App\Models\User;
use App\Services\ResolveReviewReport;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

test('a signed in user can report a public review and only supply the reason', function (): void {
    $this->freezeSecond();
    $fixture = modelFixture('Review');
    $review = $fixture['root'];
    $reporter = User::factory()->create();
    $courseUrl = route('catalog.courses.show', $fixture['models']['Course']);
    $reportUrl = route('reviews.reports.store', $review);

    $this->actingAs($reporter)->get($courseUrl)->assertSee($reportUrl);
    $this->post($reportUrl, [
        'reason' => '  Nội dung quảng cáo.  ',
        'user_id' => $fixture['models']['User']->id,
        'review_id' => 0,
        'status' => 'resolved',
        'resolved_by' => $reporter->id,
        'resolved_at' => now(),
        'resolution' => 'Bỏ qua',
    ])->assertRedirect($courseUrl.'#review-'.$review->id)->assertSessionHasNoErrors();

    $report = $review->reports()->sole();
    $this->assertDatabaseHas(ReviewReport::class, [
        'id' => $report->id, 'user_id' => $reporter->id, 'reason' => 'Nội dung quảng cáo.',
        'status' => 'pending', 'created_at' => now(), 'resolved_by' => null,
        'resolved_at' => null, 'resolution' => null,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'review.reported', 'actor_id' => $reporter->id,
        'review_id' => $review->id, 'report_id' => $report->id, 'to_status' => 'pending',
    ]);
    $this->get($courseUrl)->assertSeeText('Đã gửi báo cáo.')->assertDontSeeText($report->reason);
});

test('guests must sign in before reporting a review', function (): void {
    $fixture = modelFixture('Review');
    $review = $fixture['root'];
    $url = route('reviews.reports.store', $review);

    $this->get(route('catalog.courses.show', $fixture['models']['Course']))->assertDontSee($url);
    $this->post($url, ['reason' => 'Spam'])->assertRedirectToRoute('login');

    $this->assertDatabaseMissing(ReviewReport::class, ['review_id' => $review->id]);
});

test('only the form for the reported review shows its validation error', function (mixed $reason, string $error): void {
    $fixture = modelFixture('Review');
    $course = $fixture['models']['Course'];
    $review = $fixture['root'];
    $other = $course->enrollments()->forceCreate(['user_id' => User::factory()->create()->id, 'enrolled_at' => now()])
        ->review()->forceCreate(['rating' => 2]);
    $courseUrl = route('catalog.courses.show', $course);

    $this->actingAs(User::factory()->create())->post(route('reviews.reports.store', $review), ['reason' => $reason])
        ->assertRedirect($courseUrl.'#review-'.$review->id)
        ->assertSessionHasErrors(['reason' => $error], errorBag: 'review-'.$review->id);

    $this->get($courseUrl)->assertSeeText($error)
        ->assertSee('id="reason-'.$review->id.'-error"', false)
        ->assertDontSee('id="reason-'.$other->id.'-error"', false)
        ->assertDontSee('<b>spam</b>', false);
    $this->assertDatabaseMissing(ReviewReport::class, ['review_id' => $review->id]);
})->with([
    'blank' => ["  \n ", 'Vui lòng nhập lý do báo cáo.'],
    'wrong type' => [['Spam'], 'Lý do báo cáo phải là văn bản.'],
    'too many bytes' => ['<b>spam</b>'.str_repeat('á', 32768), 'Lý do báo cáo quá dài. Vui lòng viết ngắn hơn.'],
]);

test('a review must still be publicly visible when the report is submitted', function (string $state): void {
    $fixture = modelFixture('Review');
    $review = $fixture['root'];
    $course = $fixture['models']['Course'];
    match ($state) {
        'hidden' => $review->forceFill(['status' => 'hidden'])->saveOrFail(),
        'deleted' => $review->forceFill(['status' => 'deleted', 'deleted_at' => now()])->saveOrFail(),
        'unpublished' => $course->forceFill(['status' => 'unpublished'])->saveOrFail(),
        'removed course' => $course->delete(),
    };

    $this->actingAs(User::factory()->create())
        ->post(route('reviews.reports.store', $review), ['reason' => 'Spam'])->assertNotFound();

    $this->assertDatabaseMissing(ReviewReport::class, ['review_id' => $review->id]);
})->with(['hidden', 'deleted', 'unpublished', 'removed course']);

test('a locked user cannot report a review', function (): void {
    $review = modelFixture('Review')['root'];

    $this->actingAs(User::factory()->locked()->create())
        ->postJson(route('reviews.reports.store', $review), ['reason' => 'Spam'])->assertForbidden();

    $this->assertDatabaseMissing(ReviewReport::class, ['review_id' => $review->id]);
});

test('author removal closes only pending reports and preserves earlier decisions against stale admin actions', function (): void {
    $this->freezeSecond();
    $fixture = modelFixture('ReviewReport');
    $review = $fixture['models']['Review'];
    $author = $fixture['models']['User'];
    $admin = User::factory()->admin()->create();
    $moderation = app(ResolveReviewReport::class);
    $decided = $fixture['root'];
    $moderation->handle($decided, $admin, 'Đã kiểm tra.', false);
    $pending = $review->reports()->forceCreate(['user_id' => $admin->id, 'reason' => 'Quảng cáo']);
    $another = $review->reports()->forceCreate(['user_id' => User::factory()->create()->id, 'reason' => 'Spam']);
    $unrelated = modelFixture('ReviewReport')['root'];
    $url = route('catalog.courses.show', $fixture['models']['Course']);
    $this->travel(1)->minute();
    $removedAt = now();

    $this->actingAs($author)->get($url)->assertSee(route('reviews.destroy', $review));
    $this->delete(route('reviews.destroy', $review))->assertRedirect($url.'#panel-reviews');
    $this->travel(1)->minute();
    expect($moderation->handle($pending, $admin, 'Gỡ đánh giá.', true))->toBeFalse();

    $this->assertDatabaseHas('reviews', ['id' => $review->id, 'status' => 'deleted', 'deleted_at' => $removedAt]);
    foreach ([$pending, $another] as $report) {
        $this->assertDatabaseHas('review_reports', [
            'id' => $report->id, 'status' => 'dismissed', 'resolved_by' => $author->id,
            'resolved_at' => $removedAt, 'resolution' => 'Tự động đóng vì tác giả đã xóa đánh giá.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'report_id' => $report->id, 'review_id' => $review->id, 'actor_id' => $author->id,
            'action' => 'review.report.dismissed', 'from_status' => 'pending', 'to_status' => 'dismissed',
        ]);
    }
    $this->assertDatabaseHas('review_reports', [
        'id' => $decided->id, 'resolved_by' => $admin->id, 'resolution' => 'Đã kiểm tra.',
    ]);
    expect($unrelated->refresh()->status)->toBe('pending');
    $this->get($url)->assertDontSeeText($review->comment)->assertSeeText('Đã xóa đánh giá.');
});

test('other users cannot remove a review or close its reports as the author', function (): void {
    $report = modelFixture('ReviewReport')['root'];
    $review = $report->review;
    $url = route('reviews.destroy', $review);

    $this->actingAs(User::factory()->create())->get(route('catalog.courses.show', $review->enrollment->course))
        ->assertDontSee('action="'.$url.'"', false);
    $this->delete($url)->assertForbidden();

    $this->assertNotSoftDeleted($review);
    expect($report->refresh()->status)->toBe('pending');
});

test('failure to save submission history leaves no report and lets the user retry', function (): void {
    $fixture = modelFixture('Review');
    $review = $fixture['root'];
    $courseUrl = route('catalog.courses.show', $fixture['models']['Course']);
    $reason = 'Spam <script>alert(1)</script>';
    Exceptions::fake();
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_starts_with($query, 'insert into `audit_logs`')) {
            throw new QueryException('mysql', $query, [], new RuntimeException('Audit unavailable'));
        }
    });

    $this->actingAs(User::factory()->create())->post(route('reviews.reports.store', $review), ['reason' => $reason])
        ->assertRedirect($courseUrl.'#review-'.$review->id);

    Exceptions::assertReported(QueryException::class);
    $this->assertDatabaseMissing(ReviewReport::class, ['review_id' => $review->id]);
    $this->get($courseUrl)
        ->assertSeeText('Chưa thể gửi báo cáo. Vui lòng thử lại.')
        ->assertSee($reason)->assertDontSee($reason, false)->assertDontSeeText('Audit unavailable');
});

test('a failed automatic closure rolls back the review removal and the original admin decision', function (): void {
    $report = modelFixture('ReviewReport')['root'];
    $admin = User::factory()->admin()->create();
    $other = $report->review->reports()->forceCreate(['user_id' => $admin->id, 'reason' => 'Spam']);
    DB::connection()->beforeExecuting(function (string $query, array $bindings) use ($other): void {
        if (str_starts_with($query, 'insert into `audit_logs`')
            && in_array('review.report.resolved.'.$other->id, $bindings, true)) {
            throw new QueryException('mysql', $query, [], new RuntimeException('Audit unavailable'));
        }
    });

    expect(fn () => app(ResolveReviewReport::class)->handle($report, $admin, 'Vi phạm.', true))
        ->toThrow(QueryException::class);

    $this->assertNotSoftDeleted($report->review);
    expect($report->refresh()->status)->toBe('pending');
    expect($other->refresh()->status)->toBe('pending');
    $this->assertDatabaseMissing('audit_logs', ['review_id' => $report->review_id]);
});
