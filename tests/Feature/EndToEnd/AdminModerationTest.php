<?php

use App\Filament\Pages\InstructorQuality;
use App\Filament\Pages\ReviewStats;
use App\Filament\Resources\ReviewReports\Pages\ListReviewReports;
use App\Filament\Resources\ReviewReports\Pages\ViewReviewReport;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

require_once __DIR__.'/../../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo('2026-12-01 03:00:00');
});

test('a student report reaches admin alerts and removing the review closes the case and hides it in the catalog', function (): void {
    $fixture = modelFixture('Review');
    $review = $fixture['root'];
    $admin = User::factory()->admin()->create();
    $reporter = User::factory()->create();
    $detail = route('catalog.courses.show', $fixture['models']['Course']);
    $reason = 'Bình luận chứa liên kết quảng cáo';
    $resolution = 'Đã xác minh và gỡ quảng cáo';

    $this->actingAs($reporter)->get($detail)->assertSeeText($review->comment);
    $this->post(route('reviews.reports.store', $review), ['reason' => $reason])
        ->assertRedirect($detail.'#review-'.$review->id);
    $report = $review->reports()->sole();
    $case = route('filament.admin.resources.review-reports.view', $report);
    $this->get($case)->assertForbidden();

    Livewire::actingAs($admin)->test('admin-alert-list')->assertSee($case)->assertSeeText($reason)
        ->call('markRead', 'report', $report->id)->assertSee('Đã đọc');
    $this->get($case)->assertSeeText([$review->comment, $reason]);
    Livewire::test(ListReviewReports::class)->set('activeTab', 'pending')
        ->filterTable('course', $fixture['models']['Course'])->filterTable('rating', 5)
        ->assertCanSeeTableRecords([$report])
        ->callAction(TestAction::make('resolve_remove')->table($report), data: ['resolution' => $resolution])
        ->assertHasNoActionErrors()->assertCanNotSeeTableRecords([$report])
        ->set('activeTab', 'resolved')->assertCanSeeTableRecords([$report]);
    $this->assertDatabaseHas('review_reports', [
        'id' => $report->id, 'status' => 'resolved', 'resolved_by' => $admin->id, 'resolution' => $resolution,
    ]);
    $this->assertSoftDeleted($review);
    Livewire::test('admin-alert-list')->assertDontSee($case);
    $this->get($case)->assertSeeText([$review->comment, $resolution]);
    $this->actingAs($reporter)->get($detail)->assertDontSeeText($review->comment);
});

test('a dismissed report preserves the public review until separate moderation updates both rating reports', function (
    int $rating, string $ranking, string $average,
): void {
    $fixture = modelFixture('ReviewReport');
    $report = $fixture['root'];
    $review = $fixture['models']['Review'];
    $review->forceFill(['rating' => $rating, 'created_at' => now()->subDay()])->saveOrFail();
    $course = $fixture['models']['Course'];
    $instructor = $fixture['models']['Instructor'];
    $admin = User::factory()->admin()->create();
    $filters = ['startDate' => '2026-11-29', 'endDate' => '2026-12-01', 'categoryId' => $course->category_id];
    $stats = ReviewStats::getUrl(['filters' => $filters]);
    $reviews = ReviewResource::getUrl($ranking, ['course' => $course->id, 'reviewFilters' => $filters]);

    Livewire::actingAs($admin)->test(ViewReviewReport::class, ['record' => $report->id])
        ->callAction('dismiss')->assertHasNoActionErrors()->assertActionHidden('resolve_remove');
    $this->get(route('catalog.courses.show', $course))->assertSeeText($review->comment);
    Livewire::withoutLazyLoading();
    $this->get($stats)->assertSee($reviews);
    $this->get($reviews)->assertSeeText($review->comment);
    Livewire::test(InstructorQuality::class)->searchTable($instructor->name)->assertSeeText($average)
        ->mountAction(TestAction::make('ratingDistribution')->table($instructor))
        ->assertMountedActionModalSee('Đánh giá của '.$instructor->name);

    Livewire::test(ListReviews::class)->filterTable('course', $course)->filterTable('rating', $rating)
        ->assertCanSeeTableRecords([$review]);
    Livewire::test(ViewReview::class, ['record' => $review->id])->assertSeeText($review->comment)
        ->callAction('delete_review')->assertHasNoActionErrors();
    Livewire::test(ListReviews::class)->set('activeTab', 'deleted')->assertCanSeeTableRecords([$review]);
    $this->assertDatabaseHas('review_reports', ['id' => $report->id, 'status' => 'dismissed', 'resolved_by' => $admin->id]);
    Livewire::withoutLazyLoading();
    $this->get($stats)->assertDontSee($reviews)->assertSeeTextInOrder(['Tổng số đánh giá', '0']);
    Livewire::test(InstructorQuality::class)->searchTable($instructor->name)
        ->assertSeeText('Chưa có đánh giá')->assertDontSeeText($average);
})->with([
    'low ratings' => [2, 'course-low-ratings', '2,0 / 5'],
    'five stars' => [5, 'course-five-star-reviews', '5,0 / 5'],
]);
