<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use App\Notifications\CourseApprovedNotification;
use App\Notifications\CourseRejectedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CourseGovernance
{
    private const STALE_COURSE = 'Khóa học không còn tồn tại hoặc đã thay đổi.';

    public function __construct(private CoursePublicationValidator $validator) {}

    public function submit(User $actor, Course $course, int $expectedContentVersion): CourseSubmission
    {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        $snapshot = $this->buildContentSnapshot($course);
        $this->validator->assertContentReady($snapshot);

        return DB::transaction(function () use ($actor, $course, $expectedContentVersion, $snapshot): CourseSubmission {
            $instructor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $draft = $this->lockCourse($course);
            Gate::forUser($instructor)->authorize('updateAsInstructor', $draft);

            if ($draft->content_version !== $expectedContentVersion || ! $draft->updated_at->equalTo($course->updated_at)) {
                throw new InvalidArgumentException('Bản nháp đã thay đổi. Hãy tải lại trang trước khi gửi duyệt.');
            }

            $this->validator->assertValidPricing($draft);
            $revision = $this->createRevision($instructor, $draft, $snapshot);
            $submission = $draft->submissions()->forceCreate([
                'revision_id' => $revision->id,
                'submitted_by' => $instructor->id,
                'status' => 'pending',
                'submitted_at' => now(),
            ]);

            $this->recordAuditLog(
                actor: $instructor,
                course: $draft,
                action: 'course.submitted',
                toStatus: 'pending',
                submissionId: $submission->id,
                revisionId: $revision->id,
            );

            return $submission;
        });
    }

    public function approve(User $actor, Course $course, ?CourseSubmission $submission = null): CourseSubmission
    {
        $this->authorizeCourseManagement($actor);
        $pending = $this->pendingSubmission($course, $submission);
        $this->validator->assertContentReady($pending->revision->content_snapshot);

        $approved = DB::transaction(function () use ($actor, $course, $pending): CourseSubmission {
            $freshCourse = $this->lockCourseForReview($actor, $course);
            $submission = $this->lockSubmission($freshCourse, $pending);
            $submission->forceFill([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->saveOrFail();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.approved',
                fromStatus: 'pending',
                toStatus: 'approved',
                submissionId: $submission->id,
                revisionId: $submission->revision_id,
            );

            $this->publishApprovedRevision($actor, $freshCourse, $submission);

            return $submission;
        });

        $approved->course->instructor?->notify(new CourseApprovedNotification($approved->course, $approved));

        return $approved;
    }

    public function reject(User $actor, Course $course, string $reason, ?CourseSubmission $submission = null): CourseSubmission
    {
        $this->authorizeCourseManagement($actor);
        $cleanReason = Str::trim($reason);

        if ($cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do từ chối khóa học.');
        }

        $pending = $this->pendingSubmission($course, $submission);
        $rejected = DB::transaction(function () use ($actor, $course, $cleanReason, $pending): CourseSubmission {
            $freshCourse = $this->lockCourseForReview($actor, $course);
            $submission = $this->lockSubmission($freshCourse, $pending);
            $submission->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'reason' => $cleanReason,
            ])->saveOrFail();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.rejected',
                fromStatus: 'pending',
                toStatus: 'rejected',
                reason: $cleanReason,
                submissionId: $submission->id,
                revisionId: $submission->revision_id,
            );

            return $submission;
        });

        $rejected->course->instructor?->notify(new CourseRejectedNotification($rejected->course, $rejected, $cleanReason));

        return $rejected;
    }

    public function publish(User $actor, Course $course, ?CourseSubmission $expected = null): Course
    {
        $this->authorizeCourseManagement($actor);

        $approved = $course->submissions()
            ->where('status', 'approved')
            ->whereHas('course', fn (Builder $query): Builder => $query
                ->where('status', 'unpublished')
                ->whereColumn('courses.published_revision_id', 'course_submissions.revision_id'))
            ->first();

        if ($expected !== null && ($approved === null || $expected->isNot($approved) || $expected->revision_id !== $approved->revision_id)) {
            throw new InvalidArgumentException(self::STALE_COURSE);
        }

        if ($approved === null) {
            throw new InvalidArgumentException('Chỉ có thể xuất bản lại phiên bản đã được duyệt và gỡ xuất bản.');
        }

        $this->validator->assertContentReady($approved->revision->content_snapshot);

        return DB::transaction(function () use ($actor, $course, $approved): Course {
            $freshCourse = $this->lockCourseForReview($actor, $course);
            if ($freshCourse->status !== 'unpublished'
                || $freshCourse->published_revision_id !== $approved->revision_id
                || $freshCourse->hasPendingSubmission()) {
                throw new InvalidArgumentException(self::STALE_COURSE);
            }

            $submission = $this->lockSubmission($freshCourse, $approved);
            $this->publishApprovedRevision($actor, $freshCourse, $submission);

            return $freshCourse;
        });
    }

    private function pendingSubmission(Course $course, ?CourseSubmission $submission): CourseSubmission
    {
        $query = $course->submissions()->has('course')->where('status', 'pending');

        if ($submission !== null) {
            $query->whereKey($submission->id)->where('revision_id', $submission->revision_id);
        }

        return $query->latest('id')->first() ?? throw new InvalidArgumentException(self::STALE_COURSE);
    }

    private function lockCourseForReview(User $actor, Course $course): Course
    {
        $this->authorizeCourseManagement(User::query()->sharedLock()->find($actor->id));

        return $this->lockCourse($course);
    }

    private function lockCourse(Course $course): Course
    {
        return Course::query()->lockForUpdate()->find($course->id)
            ?? throw new InvalidArgumentException(self::STALE_COURSE);
    }

    private function lockSubmission(Course $course, CourseSubmission $expected): CourseSubmission
    {
        $submission = $course->submissions()
            ->whereKey($expected->id)
            ->where('revision_id', $expected->revision_id)
            ->where('submitted_by', $course->instructor_id)
            ->where('status', $expected->status)
            ->lockForUpdate()
            ->first() ?? throw new InvalidArgumentException(self::STALE_COURSE);

        $submission->setRelation('course', $course);
        $submission->setRelation('revision', $expected->revision);

        return $submission;
    }

    private function publishApprovedRevision(User $actor, Course $course, CourseSubmission $submission): void
    {
        if ($course->blocked_at !== null) {
            throw new InvalidArgumentException('Không thể xuất bản khóa học đang bị khóa.');
        }

        $this->validator->assertValidPricing($course);
        $fromStatus = $course->status;
        $course->forceFill([
            'status' => 'published',
            'published_revision_id' => $submission->revision_id,
            'published_at' => $course->published_at ?? now(),
        ])->saveOrFail();

        $this->recordAuditLog(
            actor: $actor,
            course: $course,
            action: 'course.published',
            fromStatus: $fromStatus,
            toStatus: 'published',
            submissionId: $submission->id,
            revisionId: $submission->revision_id,
        );
    }

    public function unpublish(User $actor, Course $course, ?string $reason = null): Course
    {
        $this->authorizeCourseManagement($actor);

        $cleanReason = filled($reason) ? trim($reason) : null;

        return DB::transaction(function () use ($actor, $course, $cleanReason): Course {
            $freshCourse = Course::query()
                ->whereKey($course->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($freshCourse === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            if ($freshCourse->status !== 'published') {
                throw new InvalidArgumentException('Chỉ có thể gỡ xuất bản khóa học đang ở trạng thái Đã xuất bản.');
            }

            $freshCourse->forceFill([
                'status' => 'unpublished',
            ])->save();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.unpublished',
                fromStatus: 'published',
                toStatus: 'unpublished',
                reason: $cleanReason,
                revisionId: $freshCourse->published_revision_id,
            );

            return $freshCourse;
        });
    }

    public function hasDeletionConstraints(Course $course): bool
    {
        return $course->enrollments()->exists()
            || $course->orders()->exists();
    }

    public function softDelete(User $actor, Course $course): void
    {
        $this->authorizeCourseManagement($actor);

        DB::transaction(function () use ($actor, $course): void {
            $freshCourse = Course::query()
                ->whereKey($course->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($freshCourse === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            if ($this->hasDeletionConstraints($freshCourse)) {
                throw new InvalidArgumentException('Không thể xóa khóa học đã có học viên. Vui lòng Unpublish.');
            }

            $fromStatus = $freshCourse->status;

            $freshCourse->delete();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.deleted',
                fromStatus: $fromStatus,
                toStatus: 'deleted',
            );
        });
    }

    /**
     * @param  array<string, mixed>  $beforeData
     * @param  array<string, mixed>  $afterData
     */
    public function recordMetadataUpdate(User $actor, Course $course, array $beforeData, array $afterData): void
    {
        $this->authorizeCourseManagement($actor);

        if ($beforeData === $afterData) {
            return;
        }

        $this->recordAuditLog(
            actor: $actor,
            course: $course,
            action: 'course.updated',
            beforeData: $beforeData,
            afterData: $afterData,
        );
    }

    protected function authorizeCourseManagement(?User $actor): void
    {
        if (! $actor?->hasPermission('courses.manage')) {
            throw new InvalidArgumentException('Chỉ quản trị viên đang hoạt động mới được phép thực thi.');
        }
    }

    /** @param array<string, mixed> $snapshot */
    private function createRevision(User $actor, Course $course, array $snapshot): CourseRevision
    {
        $envelope = [
            'title' => $course->title,
            'category_id' => (string) $course->category_id,
            'level' => $course->level,
            'thumbnail' => $course->thumbnail,
            'content_snapshot' => $snapshot,
        ];

        $snapshotHash = hash(
            'sha256',
            json_encode($this->canonicalize($envelope), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );

        $previous = $course->revisions()->latest('version_no')->first(['version_no', 'snapshot_hash']);
        if ($previous?->snapshot_hash === $snapshotHash) {
            throw new InvalidArgumentException('Vui lòng cập nhật nội dung khóa học trước khi gửi duyệt lại.');
        }

        $revision = new CourseRevision;
        $revision->forceFill([
            'course_id' => $course->id,
            'version_no' => ($previous?->version_no ?? 0) + 1,
            'source_edit_version' => $course->content_version,
            'title' => $course->title,
            'category_id' => $course->category_id,
            'level' => $course->level,
            'thumbnail' => $course->thumbnail,
            'content_snapshot' => $snapshot,
            'snapshot_hash' => $snapshotHash,
            'created_by' => $actor->id,
            'created_at' => now(),
        ]);
        $revision->saveOrFail();

        return $revision;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildContentSnapshot(Course $course): array
    {
        $sections = $course->sections()
            ->whereNull('archived_at')
            ->with([
                'lessons' => fn ($query) => $query->whereNull('archived_at')->orderBy('order_index'),
                'lessons.assets' => fn ($query) => $query->whereNull('archived_at')->orderBy('order_index'),
            ])
            ->orderBy('order_index')
            ->get();

        return [
            'schema_version' => 1,
            'short_description' => $course->short_description,
            'description' => $course->description,
            'objectives' => $course->objectives,
            'prerequisites' => $course->prerequisites,
            'sections' => $sections->map(fn (Section $section): array => [
                'section_id' => (string) $section->id,
                'title' => $section->title,
                'description' => $section->description,
                'order_index' => $section->order_index,
                'lessons' => $section->lessons->map(fn (Lesson $lesson): array => [
                    'lesson_id' => (string) $lesson->id,
                    'title' => $lesson->title,
                    'content' => $lesson->content,
                    'media_type' => $lesson->media_type,
                    'duration' => $lesson->duration,
                    'order_index' => $lesson->order_index,
                    'assets' => $lesson->assets->map(fn (LessonAsset $asset): array => [
                        'asset_id' => (string) $asset->id,
                    ] + $asset->only([
                        'kind',
                        'storage_disk',
                        'object_key',
                        'object_version',
                        'original_name',
                        'mime_type',
                        'size_bytes',
                        'sha256',
                        'order_index',
                    ]))->all(),
                ])->all(),
            ])->all(),
        ];
    }

    protected function canonicalize(mixed $value): mixed
    {
        if (is_float($value)) {
            throw new InvalidArgumentException('Snapshot values cannot contain floating point numbers.');
        }

        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>|null  $beforeData
     * @param  array<string, mixed>|null  $afterData
     */
    protected function recordAuditLog(
        User $actor,
        Course $course,
        string $action,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $reason = null,
        ?int $submissionId = null,
        ?int $revisionId = null,
        ?array $beforeData = null,
        ?array $afterData = null,
    ): void {
        $now = now();

        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id,
            'course_id' => $course->id,
            'submission_id' => $submissionId,
            'revision_id' => $revisionId,
            'action' => $action,
            'idempotency_key' => $action.'-'.$course->id.'-'.Str::uuid(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'before_data' => $beforeData !== null ? json_encode($beforeData, JSON_THROW_ON_ERROR) : null,
            'after_data' => $afterData !== null ? json_encode($afterData, JSON_THROW_ON_ERROR) : null,
            'occurred_at' => $now,
            'created_at' => $now,
        ]);
    }
}
