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
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CourseGovernance
{
    public function approve(User $actor, Course $course, ?CourseSubmission $submission = null): CourseSubmission
    {
        $this->authorizeCourseManagement($actor);

        $approvedSubmission = DB::transaction(function () use ($actor, $course, $submission): CourseSubmission {
            $freshCourse = Course::query()
                ->whereKey($course->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($freshCourse === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            $pendingQuery = CourseSubmission::query()
                ->where('course_id', $freshCourse->id)
                ->where('status', 'pending')
                ->lockForUpdate();

            if ($submission !== null) {
                $pendingQuery->whereKey($submission->id);
            } else {
                $pendingQuery->orderByDesc('id');
            }

            $pendingSubmission = $pendingQuery->first();

            if ($pendingSubmission === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            $revision = CourseRevision::query()
                ->whereKey($pendingSubmission->revision_id)
                ->where('course_id', $freshCourse->id)
                ->first();

            if ($revision === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            $this->assertValidPricing($freshCourse);

            $now = now();
            $fromCourseStatus = $freshCourse->status;

            $pendingSubmission->forceFill([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ])->save();

            $freshCourse->forceFill([
                'status' => 'published',
                'published_revision_id' => $revision->id,
                'published_at' => $freshCourse->published_at ?? $now,
                'blocked_at' => null,
                'blocked_by' => null,
                'block_reason' => null,
            ])->save();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.approved',
                fromStatus: 'pending',
                toStatus: 'approved',
                submissionId: $pendingSubmission->id,
                revisionId: $revision->id,
            );

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.published',
                fromStatus: $fromCourseStatus,
                toStatus: 'published',
                submissionId: $pendingSubmission->id,
                revisionId: $revision->id,
            );

            return $pendingSubmission;
        });

        $approvedSubmission->loadMissing(['course.instructor', 'submitter']);

        if ($approvedSubmission->course instanceof Course) {
            $this->notifySubmissionRecipients(
                $approvedSubmission,
                new CourseApprovedNotification($approvedSubmission->course, $approvedSubmission),
            );
        }

        return $approvedSubmission;
    }

    public function reject(User $actor, Course $course, string $reason, ?CourseSubmission $submission = null): CourseSubmission
    {
        $this->authorizeCourseManagement($actor);

        $cleanReason = trim($reason);

        if ($cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do từ chối khóa học.');
        }

        $rejectedSubmission = DB::transaction(function () use ($actor, $course, $cleanReason, $submission): CourseSubmission {
            $freshCourse = Course::query()
                ->whereKey($course->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($freshCourse === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            $pendingQuery = CourseSubmission::query()
                ->where('course_id', $freshCourse->id)
                ->where('status', 'pending')
                ->lockForUpdate();

            if ($submission !== null) {
                $pendingQuery->whereKey($submission->id);
            } else {
                $pendingQuery->orderByDesc('id');
            }

            $pendingSubmission = $pendingQuery->first();

            if ($pendingSubmission === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            $now = now();

            $pendingSubmission->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
                'reason' => $cleanReason,
            ])->save();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.rejected',
                fromStatus: 'pending',
                toStatus: 'rejected',
                reason: $cleanReason,
                submissionId: $pendingSubmission->id,
                revisionId: $pendingSubmission->revision_id,
            );

            return $pendingSubmission;
        });

        $rejectedSubmission->loadMissing(['course.instructor', 'submitter']);

        if ($rejectedSubmission->course instanceof Course) {
            $this->notifySubmissionRecipients(
                $rejectedSubmission,
                new CourseRejectedNotification($rejectedSubmission->course, $rejectedSubmission, $cleanReason),
            );
        }

        return $rejectedSubmission;
    }

    public function publish(User $actor, Course $course): Course
    {
        $this->authorizeCourseManagement($actor);

        return DB::transaction(function () use ($actor, $course): Course {
            $freshCourse = Course::query()
                ->whereKey($course->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($freshCourse === null) {
                throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
            }

            if ($freshCourse->status === 'published') {
                throw new InvalidArgumentException('Khóa học đang ở trạng thái Đã xuất bản.');
            }

            $this->assertValidPricing($freshCourse);
            $this->assertPublishContentReadiness($freshCourse);

            $revision = $this->resolveOrCreateRevision($actor, $freshCourse);
            $fromStatus = $freshCourse->status;
            $now = now();

            $freshCourse->forceFill([
                'status' => 'published',
                'published_revision_id' => $revision->id,
                'published_at' => $freshCourse->published_at ?? $now,
                'blocked_at' => null,
                'blocked_by' => null,
                'block_reason' => null,
            ])->save();

            $this->recordAuditLog(
                actor: $actor,
                course: $freshCourse,
                action: 'course.published',
                fromStatus: $fromStatus,
                toStatus: 'published',
                revisionId: $revision->id,
            );

            return $freshCourse;
        });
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

    protected function authorizeCourseManagement(User $actor): void
    {
        if (! $actor->hasPermission('courses.manage')) {
            throw new InvalidArgumentException('Chỉ quản trị viên đang hoạt động mới được phép thực thi.');
        }
    }

    protected function assertValidPricing(Course $course): void
    {
        $price = (float) $course->price;

        if ($price < 0 || fmod($price, 1.0) !== 0.0) {
            throw new InvalidArgumentException('Giá khóa học không hợp lệ.');
        }

        if ($course->sale_price !== null) {
            $salePrice = (float) $course->sale_price;

            if ($salePrice <= 0 || $salePrice >= $price || fmod($salePrice, 1.0) !== 0.0) {
                throw new InvalidArgumentException('Giá khuyến mãi khóa học không hợp lệ.');
            }
        }
    }

    protected function assertPublishContentReadiness(Course $course): void
    {
        $sections = $course->sections()
            ->whereNull('archived_at')
            ->with([
                'lessons' => fn ($query) => $query->whereNull('archived_at')->orderBy('order_index'),
                'lessons.assets' => fn ($query) => $query->whereNull('archived_at')->orderBy('order_index'),
            ])
            ->orderBy('order_index')
            ->get();

        if ($sections->isEmpty()) {
            throw new InvalidArgumentException('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');
        }

        foreach ($sections as $section) {
            if ($section->lessons->isEmpty()) {
                throw new InvalidArgumentException('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');
            }

            foreach ($section->lessons as $lesson) {
                if ($lesson->media_type === 'video') {
                    $hasVideoAsset = $lesson->assets->contains(
                        fn (LessonAsset $asset): bool => $asset->kind === 'video'
                    );

                    if (! $hasVideoAsset) {
                        throw new InvalidArgumentException('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');
                    }
                } elseif (trim((string) $lesson->content) === '') {
                    throw new InvalidArgumentException('Khóa học chưa đủ điều kiện xuất bản do thiếu nội dung bài học.');
                }
            }
        }
    }

    protected function resolveOrCreateRevision(User $actor, Course $course): CourseRevision
    {
        $snapshot = $this->buildContentSnapshot($course);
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

        $existing = $course->revisions()
            ->where('snapshot_hash', $snapshotHash)
            ->latest('version_no')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $nextVersion = ((int) $course->revisions()->max('version_no')) + 1;

        $revision = new CourseRevision;
        $revision->forceFill([
            'course_id' => $course->id,
            'version_no' => $nextVersion,
            'source_edit_version' => max(1, (int) $course->content_version),
            'title' => $course->title,
            'category_id' => $course->category_id,
            'level' => $course->level,
            'thumbnail' => $course->thumbnail,
            'content_snapshot' => $snapshot,
            'snapshot_hash' => $snapshotHash,
            'created_by' => $actor->id,
            'created_at' => now(),
        ]);
        $revision->save();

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

    protected function notifySubmissionRecipients(CourseSubmission $submission, BaseNotification $notification): void
    {
        $recipients = collect([$submission->course?->instructor, $submission->submitter])
            ->filter(fn (?User $user): bool => $user instanceof User && $user->deleted_at === null)
            ->unique('id');

        foreach ($recipients as $recipient) {
            $recipient->notify($notification);
        }
    }
}
