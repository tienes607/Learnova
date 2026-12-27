<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

/**
 * @return array{course: Course, learner: User, enrollment: Enrollment, grant: EnrollmentGrant}
 */
function createPaidReviewContext(): array
{
    $fixture = modelFixture('EnrollmentGrant');
    $course = $fixture['models']['Course'];
    $learner = $fixture['models']['User'];
    $enrollment = $fixture['models']['Enrollment'];
    $enrollment->markStarted();
    $grant = $fixture['root'];

    $course->forceFill(['price' => '100000', 'sale_price' => null])->saveOrFail();
    $order = Order::factory()->forCourse($course, $learner)->create();
    $paidAt = now();
    $payment = Payment::factory()->forOrder($order)->create([
        'status' => 'succeeded',
        'provider_transaction_id' => 'review-'.Str::uuid(),
        'verified_at' => $paidAt,
        'succeeded_at' => $paidAt,
        'verification_source' => 'ipn',
    ]);

    $order->forceFill([
        'status' => 'paid',
        'settled_payment_id' => $payment->getKey(),
        'paid_at' => $paidAt,
    ])->saveOrFail();

    $grant->forceFill([
        'source' => 'paid',
        'source_key' => 'paid-review-'.$payment->getKey(),
        'payment_id' => $payment->getKey(),
    ])->saveOrFail();

    return compact('course', 'learner', 'enrollment', 'grant');
}

function createCourseReview(Enrollment $enrollment, int $rating, ?string $comment, string $status = 'published'): Review
{
    return $enrollment->review()->forceCreate([
        'rating' => $rating,
        'comment' => $comment,
        'status' => $status,
    ]);
}

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
});

test('a free learner must start studying before creating and editing a review', function (): void {
    $models = modelFixture('EnrollmentGrant')['models'];
    $this->actingAs($models['User']);
    $course = $models['Course'];
    $this->get(route('catalog.courses.show', $course))->assertDontSee('Viết đánh giá khóa học');
    $this->post(route('reviews.store', $course), ['rating' => 5])->assertForbidden();
    $models['Enrollment']->markStarted();
    $this->get(route('catalog.courses.show', $course))->assertSee('Viết đánh giá khóa học');
    $this->post(route('reviews.store', $course), ['rating' => 5])->assertSessionHas('review_saved');
    $review = $models['Enrollment']->review()->sole();
    $this->put(route('reviews.update', $review), ['rating' => 4])->assertSessionHas('review_saved');
    expect($review->fresh()->rating)->toBe(4);
});

test('a learner with a paid active grant can submit a review and its rating appears in the course summary', function (): void {
    $context = createPaidReviewContext();
    $courseUrl = route('catalog.courses.show', $context['course']);

    $this->actingAs($context['learner'])->get($courseUrl)
        ->assertSee('Viết đánh giá khóa học')
        ->assertSee('Chia sẻ nhận xét và chấm từ 1 đến 5 sao.')
        ->assertSee('learnova-control', false)
        ->assertSee('learnova-primary', false);

    $this->post(route('reviews.store', $context['course']), [
        'rating' => '5',
        'comment' => '  Nội dung rất dễ hiểu.  ',
    ])->assertRedirect($courseUrl.'#panel-reviews')->assertSessionHas('review_saved', true);

    $review = $context['enrollment']->review()->sole();
    $this->assertDatabaseHas(Review::class, [
        'id' => $review->getKey(),
        'enrollment_id' => $context['enrollment']->getKey(),
        'rating' => 5,
        'comment' => 'Nội dung rất dễ hiểu.',
        'status' => 'published',
    ]);

    $this->get($courseUrl)
        ->assertSee('Nội dung rất dễ hiểu.')
        ->assertSee('5.0')
        ->assertSee('Đánh giá (1)');
});

test('a review requires a rating between one and five', function (string $rating, string $message): void {
    $context = createPaidReviewContext();
    $courseUrl = route('catalog.courses.show', $context['course']);

    $this->actingAs($context['learner'])->post(route('reviews.store', $context['course']), [
        'rating' => $rating,
        'comment' => 'Nhận xét hợp lệ.',
    ])->assertRedirect($courseUrl.'#panel-reviews')->assertSessionHasErrors(['rating' => $message]);

    $this->assertDatabaseMissing(Review::class, ['enrollment_id' => $context['enrollment']->getKey()]);
})->with([
    'below range' => ['0', 'Số sao phải từ 1 đến 5.'],
    'above range' => ['6', 'Số sao phải từ 1 đến 5.'],
    'not an integer' => ['4.5', 'Số sao phải là số nguyên từ 1 đến 5.'],
]);

test('a learner can update their review without exposing unescaped comment content', function (): void {
    $context = createPaidReviewContext();
    $review = createCourseReview($context['enrollment'], 2, 'Bản nhận xét cũ.');
    $courseUrl = route('catalog.courses.show', $context['course']);
    $unsafeComment = '<script>alert("review")</script> Nội dung mới.';

    $this->actingAs($context['learner'])->put(route('reviews.update', $review), [
        'rating' => '4',
        'comment' => $unsafeComment,
    ])->assertRedirect($courseUrl.'#panel-reviews')->assertSessionHas('review_saved', true);

    $this->assertDatabaseHas(Review::class, [
        'id' => $review->getKey(),
        'rating' => 4,
        'comment' => $unsafeComment,
        'status' => 'published',
    ]);

    $this->get($courseUrl)
        ->assertSee($unsafeComment)
        ->assertDontSee($unsafeComment, false)
        ->assertSee('4.0');
});

test('an update does not make a moderation-hidden review public again', function (): void {
    $context = createPaidReviewContext();
    $review = createCourseReview($context['enrollment'], 3, 'Nội dung đang ẩn.', 'hidden');
    $courseUrl = route('catalog.courses.show', $context['course']);

    $this->actingAs($context['learner'])->get($courseUrl)
        ->assertSee('Đánh giá đang được ẩn để quản trị viên xem xét.');

    $this->put(route('reviews.update', $review), ['rating' => '5', 'comment' => 'Đã cập nhật nội dung.'])
        ->assertRedirect($courseUrl.'#panel-reviews');

    $this->assertDatabaseHas(Review::class, [
        'id' => $review->getKey(),
        'rating' => 5,
        'comment' => 'Đã cập nhật nội dung.',
        'status' => 'hidden',
        'deleted_at' => null,
    ]);

    $this->get($courseUrl)->assertDontSee('id="review-'.$review->getKey().'"', false);
});

test('a non-purchaser cannot create a review or edit another learner review', function (): void {
    $context = createPaidReviewContext();
    $review = createCourseReview($context['enrollment'], 3, 'Nhận xét của chủ sở hữu.');
    $otherLearner = User::factory()->create();

    $this->actingAs($otherLearner)->post(route('reviews.store', $context['course']), [
        'rating' => 5,
        'comment' => 'Không có quyền học.',
    ])->assertForbidden();

    $this->put(route('reviews.update', $review), [
        'rating' => 1,
        'comment' => 'Không được sửa review của người khác.',
    ])->assertForbidden();

    $this->assertDatabaseHas(Review::class, [
        'id' => $review->getKey(),
        'rating' => 3,
        'comment' => 'Nhận xét của chủ sở hữu.',
    ]);
});

test('a revoked paid grant cannot create or update a review', function (): void {
    $context = createPaidReviewContext();
    $admin = User::factory()->admin()->create();
    $review = createCourseReview($context['enrollment'], 3, 'Nhận xét hiện có.');
    $context['grant']->forceFill([
        'revoked_at' => now(),
        'revoked_by' => $admin->getKey(),
        'revocation_reason' => 'Thu hồi quyền học.',
    ])->saveOrFail();

    $this->actingAs($context['learner'])->put(route('reviews.update', $review), [
        'rating' => 5,
        'comment' => 'Không được cập nhật.',
    ])->assertForbidden();

    $this->assertDatabaseHas(Review::class, [
        'id' => $review->getKey(),
        'rating' => 3,
        'comment' => 'Nhận xét hiện có.',
    ]);
});

test('a deleted review remains deleted and cannot be submitted again for the same enrollment', function (): void {
    $context = createPaidReviewContext();
    $review = createCourseReview($context['enrollment'], 3, 'Đánh giá đã xóa.');

    $this->actingAs($context['learner'])->delete(route('reviews.destroy', $review))
        ->assertRedirect(route('catalog.courses.show', $context['course']).'#panel-reviews');

    $this->get(route('catalog.courses.show', $context['course']))
        ->assertSee('Bạn đã xóa đánh giá cho khóa học này. Đánh giá đã xóa không thể gửi lại.')
        ->assertDontSee('Viết đánh giá khóa học');

    $this->post(route('reviews.store', $context['course']), ['rating' => 5])
        ->assertForbidden();
});
