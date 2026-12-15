<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RevenueAllocation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
});

function createPublishedFreeCourse(array $courseOverrides = [], ?User $owner = null): Course
{
    $instructor = $owner ?? User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $targetStatus = $courseOverrides['status'] ?? 'published';
    $targetPublishedAt = array_key_exists('published_at', $courseOverrides) ? $courseOverrides['published_at'] : now()->subDay();
    $blockedAt = $courseOverrides['blocked_at'] ?? null;
    $blockedBy = $courseOverrides['blocked_by'] ?? null;
    $blockReason = $courseOverrides['block_reason'] ?? null;

    $initial = array_diff_key($courseOverrides, array_flip(['status', 'published_at', 'blocked_at', 'blocked_by', 'block_reason']));

    $course = Course::factory()->for($instructor, 'instructor')->for($category)->create(array_merge([
        'title' => 'Khóa học miễn phí thực chiến',
        'price' => '0',
        'sale_price' => null,
        'currency' => 'VND',
        'status' => 'draft',
    ], $initial));

    $revision = CourseRevision::factory()->for($course)->for($category)->create([
        'version_no' => 1,
        'title' => $course->title,
        'level' => $course->level,
        'content_snapshot' => [
            'short_description' => 'Khóa học nhập môn miễn phí.',
            'sections' => [
                [
                    'id' => 1,
                    'title' => 'Chương mở đầu',
                    'position' => 1,
                    'lessons' => [
                        [
                            'id' => 1,
                            'title' => 'Bài 1: Giới thiệu',
                            'media_type' => 'text',
                            'content' => 'Nội dung bài học miễn phí.',
                            'duration' => 10,
                            'position' => 1,
                            'assets' => [],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $updates = [
        'status' => $targetStatus,
        'published_revision_id' => $targetStatus === 'draft' ? null : $revision->id,
        'published_at' => $targetStatus === 'draft' ? null : $targetPublishedAt,
    ];

    if ($blockedAt !== null) {
        $updates['blocked_at'] = $blockedAt;
        $updates['blocked_by'] = $blockedBy;
        $updates['block_reason'] = $blockReason;
    }

    $course->forceFill($updates)->saveOrFail();

    return $course->refresh();
}

test('student can enroll in a published free course immediately without creating orders or payments', function (): void {
    $student = User::factory()->create();
    $course = createPublishedFreeCourse();

    $this->actingAs($student)
        ->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Đăng ký học miễn phí')
        ->assertSee('action="'.route('courses.enroll-free', $course).'"', false)
        ->assertDontSee('Chức năng đăng ký miễn phí đang được hoàn thiện');

    $this->actingAs($student)
        ->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('learning.show', $course)
        ->assertSessionHas('status', 'Đăng ký khóa học miễn phí thành công. Chúc bạn học tốt!');

    $enrollment = Enrollment::query()
        ->where('user_id', $student->id)
        ->where('course_id', $course->id)
        ->sole();

    $grant = EnrollmentGrant::query()
        ->where('enrollment_id', $enrollment->id)
        ->sole();

    expect($grant->source)->toBe('free')
        ->and($grant->payment_id)->toBeNull()
        ->and($grant->revoked_at)->toBeNull()
        ->and($grant->granted_revision_id)->toBe($course->published_revision_id);

    $audit = AuditLog::query()
        ->where('action', 'enrollment.free_granted')
        ->where('enrollment_id', $enrollment->id)
        ->sole();

    expect($audit->actor_id)->toBe($student->id)
        ->and($audit->subject_user_id)->toBe($student->id)
        ->and($audit->course_id)->toBe($course->id)
        ->and($audit->grant_id)->toBe($grant->id)
        ->and($audit->revision_id)->toBe($course->published_revision_id);

    expect(Order::query()->where('user_id', $student->id)->where('course_id', $course->id)->exists())->toBeFalse()
        ->and(Payment::query()->whereHas('order', fn ($q) => $q->where('user_id', $student->id)->where('course_id', $course->id))->exists())->toBeFalse()
        ->and(RevenueAllocation::query()->whereHas('payment.order', fn ($q) => $q->where('user_id', $student->id)->where('course_id', $course->id))->exists())->toBeFalse();

    $this->actingAs($student)
        ->get(route('learning.show', $course))
        ->assertOk()
        ->assertSee($course->title);

    $this->actingAs($student)
        ->get(route('learning.index'))
        ->assertOk()
        ->assertSee($course->title);

    $this->actingAs($student)
        ->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Vào học ngay')
        ->assertSee('1 học viên');
});

test('repeat free enrollment submissions are idempotent and do not duplicate enrollments or audit logs', function (): void {
    $student = User::factory()->create();
    $course = createPublishedFreeCourse();

    $this->actingAs($student)
        ->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('learning.show', $course);

    $this->actingAs($student)
        ->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('learning.show', $course)
        ->assertSessionMissing('status');

    expect(Enrollment::query()->where('user_id', $student->id)->where('course_id', $course->id)->count())->toBe(1)
        ->and(EnrollmentGrant::query()->whereHas('enrollment', fn ($q) => $q->where('user_id', $student->id)->where('course_id', $course->id))->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'enrollment.free_granted')->where('subject_user_id', $student->id)->where('course_id', $course->id)->count())->toBe(1);
});

test('a revoked grant cannot be restored by re-enrolling in a free course', function (): void {
    $student = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $course = createPublishedFreeCourse();

    $enrollment = new Enrollment;
    $enrollment->forceFill([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now()->subDays(2),
    ])->save();

    $revokedAt = now()->subDay()->toImmutable();
    $grant = new EnrollmentGrant;
    $grant->forceFill([
        'enrollment_id' => $enrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'free-enrollment-'.$enrollment->id,
        'granted_at' => now()->subDays(2),
        'granted_revision_id' => $course->published_revision_id,
        'revoked_at' => $revokedAt,
        'revoked_by' => $admin->id,
        'revocation_reason' => 'Vi phạm điều khoản sử dụng.',
    ])->save();

    $this->actingAs($student)
        ->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('catalog.courses.show', $course)
        ->assertSessionHasErrors('order');

    expect($grant->refresh()->revoked_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'enrollment.free_granted')->where('enrollment_id', $enrollment->id)->count())->toBe(0);
});

test('free enrollment rejects paid courses and unavailable course states', function (string $scenario): void {
    $student = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $course = match ($scenario) {
        'paid' => createPublishedFreeCourse(['price' => '199000', 'sale_price' => null]),
        'draft' => createPublishedFreeCourse(['status' => 'draft', 'published_at' => null]),
        'unpublished' => createPublishedFreeCourse(['status' => 'unpublished']),
        'blocked' => createPublishedFreeCourse(['blocked_at' => now(), 'blocked_by' => $admin->id, 'block_reason' => 'Vi phạm']),
        'deleted' => tap(createPublishedFreeCourse(), fn (Course $c) => $c->delete()),
    };

    $this->actingAs($student)
        ->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('catalog.courses.show', $course)
        ->assertSessionHasErrors('order');

    expect(Enrollment::query()->where('user_id', $student->id)->where('course_id', $course->id)->exists())->toBeFalse();
})->with(['paid', 'draft', 'unpublished', 'blocked', 'deleted']);

test('course owner, admins, and instructors cannot self-enroll or bypass student permission on free courses', function (): void {
    $owner = User::factory()->instructor()->create();
    $otherInstructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();
    $course = createPublishedFreeCourse([], $owner);

    foreach ([$owner, $otherInstructor, $admin] as $actor) {
        $this->actingAs($actor)
            ->post(route('courses.enroll-free', $course))
            ->assertRedirectToRoute('catalog.courses.show', $course)
            ->assertSessionHasErrors('order');

        expect(Enrollment::query()->where('user_id', $actor->id)->where('course_id', $course->id)->exists())->toBeFalse();
    }
});

test('guest attempting free enrollment is sent to login and returned to the course with confirmation CTA', function (): void {
    $student = User::factory()->create(['password' => 'ValidPass123!']);
    $course = createPublishedFreeCourse();

    $this->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('login')
        ->assertSessionHas('url.intended', route('catalog.courses.show', $course))
        ->assertSessionHas('checkout.course_id', $course->id);

    $this->post(route('login.store'), [
        'email' => $student->email,
        'password' => 'ValidPass123!',
    ])->assertRedirect(route('catalog.courses.show', $course));

    $this->get(route('catalog.courses.show', $course))
        ->assertOk()
        ->assertSee('Xác nhận đăng ký miễn phí');
});

test('existing free grant remains valid when the course later becomes paid', function (): void {
    $student = User::factory()->create();
    $course = createPublishedFreeCourse();

    $this->actingAs($student)
        ->post(route('courses.enroll-free', $course))
        ->assertRedirectToRoute('learning.show', $course);

    $course->forceFill(['price' => '299000'])->saveOrFail();

    $this->actingAs($student)
        ->get(route('learning.show', $course))
        ->assertOk()
        ->assertSee($course->title);
});
