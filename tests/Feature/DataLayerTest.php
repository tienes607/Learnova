<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/ModelFixture.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
});

test('curriculum eager loading keeps course membership with a bounded query count', function (): void {
    $courses = Course::factory()->count(3)->create();
    $expectedLessons = [];
    foreach ($courses as $course) {
        $section = Section::factory()->for($course)->create();
        $expectedLessons[$course->id] = Lesson::factory()->for($section)->create()->id;
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $loaded = Course::with(['instructor', 'sections.lessons'])
            ->whereKey($courses->modelKeys())->get();
        foreach ($loaded as $course) {
            expect($course->instructor->id)->toBe($course->instructor_id);
            expect($course->sections->sole()->lessons->modelKeys())->toBe([$expectedLessons[$course->id]]);
        }
        expect(DB::getQueryLog())->toHaveCount(4);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

test('completion counts and grant filters separate active and revoked enrollments', function (): void {
    $active = modelFixture('LessonProgress');
    $revoked = modelFixture('LessonProgress');
    $grant = $revoked['models']['EnrollmentGrant'];
    $grant->revoked_at = now();
    $grant->revoked_by = User::factory()->admin()->create()->id;
    $grant->revocation_reason = 'Vi phạm nội quy';
    $grant->saveOrFail();

    $result = Enrollment::whereKey([
        $active['models']['Enrollment']->id,
        $revoked['models']['Enrollment']->id,
    ])->whereHas('grant', fn ($query) => $query->whereNull('revoked_at'))
        ->withCount(['progress as completed_lessons_count' => fn ($query) => $query->where('is_completed', true)])
        ->get();

    expect($result->modelKeys())->toBe([$active['models']['Enrollment']->id]);
    expect($result->sole()->completed_lessons_count)->toBe(1);
    $this->assertModelExists($revoked['root']);
});

test('database rejects duplicate domain identities without creating a second row', function (string $target, string $constraint): void {
    $root = modelFixture($target)['root'];
    $count = DB::table($root->getTable())->count();
    $duplicate = $root->replicate();

    try {
        $duplicate->saveOrFail();
        $this->fail('Expected a duplicate key rejection.');
    } catch (QueryException $exception) {
        expect($exception->errorInfo[1])->toBe(1062);
        expect($exception->getMessage())->toContain($constraint);
    }

    expect(DB::table($root->getTable())->count())->toBe($count);
})->with([
    'enrollment per learner and course' => ['Enrollment', 'uq_enrollments_1'],
    'completion per enrollment and lesson' => ['LessonProgress', 'uq_lesson_progress_1'],
    'review per enrollment' => ['Review', 'uq_reviews_1'],
    'revision number per course' => ['CourseRevision', 'uq_course_revisions_course_version'],
]);

test('order rejects a missing buyer while preserving its original owner', function (): void {
    $order = modelFixture('Order')['root'];
    $buyer = $order->user_id;

    try {
        DB::table('orders')->where('id', $order->id)->update(['user_id' => User::max('id') + 1]);
        $this->fail('Expected the buyer foreign key to reject an orphan order.');
    } catch (QueryException $exception) {
        expect($exception->errorInfo[1])->toBe(1452);
    }

    expect($order->fresh()->user_id)->toBe($buyer);
});

test('historical orders prevent hard deletion of their purchased revision', function (): void {
    $fixture = modelFixture('Order');
    $revision = $fixture['models']['CourseRevision'];

    try {
        DB::table('course_revisions')->where('id', $revision->id)->delete();
        $this->fail('Expected referenced revision deletion to be rejected.');
    } catch (QueryException $exception) {
        expect($exception->errorInfo[1])->toBe(1451);
    }

    $this->assertModelExists($revision);
    $this->assertModelExists($fixture['root']);
});

test('failed enrollment transaction rolls back its new grant and enrollment together', function (): void {
    $fixture = modelFixture('EnrollmentGrant');
    $otherLearner = User::factory()->create();
    $enrollmentId = null;

    try {
        DB::transaction(function () use ($fixture, $otherLearner, &$enrollmentId): void {
            $enrollment = $fixture['models']['Enrollment']->replicate();
            $enrollment->user_id = $otherLearner->id;
            $enrollment->saveOrFail();
            $enrollmentId = $enrollment->id;
            $grant = $fixture['root']->replicate();
            $grant->enrollment_id = $enrollment->id;
            $grant->saveOrFail();
        });
        $this->fail('Expected duplicate grant source to abort the transaction.');
    } catch (QueryException $exception) {
        expect($exception->errorInfo[1])->toBe(1062);
        expect($exception->getMessage())->toContain('uq_enrollment_grants_3');
    }

    expect($enrollmentId)->not->toBeNull();
    $this->assertDatabaseMissing('enrollments', ['id' => $enrollmentId]);
    $this->assertDatabaseMissing('enrollment_grants', ['enrollment_id' => $enrollmentId]);
    $this->assertModelExists($fixture['root']);
});
