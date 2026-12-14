<?php

namespace App\Services;

use App\Exceptions\MediaDeliveryUnavailableException;
use App\Exceptions\StaleCourseRevisionException;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class LearningService
{
    public const float VIDEO_COMPLETION_THRESHOLD = 0.9;

    public function __construct(
        private readonly LessonMediaAccessService $mediaAccess,
    ) {}

    /**
     * Build the "My Courses" dashboard dataset for a learner based strictly on active EnrollmentGrants (OD-11).
     *
     * @return array{
     *     filter: 'all'|'in_progress'|'completed',
     *     counts: array{total: int, in_progress: int, completed: int},
     *     continue_course: array<string, mixed>|null,
     *     courses: list<array<string, mixed>>
     * }
     */
    public function myCourses(User $user, ?string $filter = null): array
    {
        $normalizedFilter = in_array($filter, ['all', 'in_progress', 'completed'], true)
            ? $filter
            : 'all';

        $enrollments = Enrollment::query()
            ->where('user_id', $user->id)
            ->whereHas('grant', fn ($query) => $query->whereNull('revoked_at'))
            ->with([
                'grant:id,enrollment_id,source,granted_at,granted_revision_id',
                'course:id,instructor_id,category_id,title,slug,status,published_revision_id,blocked_at,thumbnail,deleted_at',
                'course.instructor:id,name',
                'course.publishedRevision:id,course_id,version_no,title,level,thumbnail,content_snapshot',
                'progress:id,enrollment_id,lesson_id,is_completed,last_accessed_at,last_position_seconds',
            ])
            ->get();

        $items = [];

        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;
            $revision = $course?->publishedRevision;

            if ($course === null || $course->trashed() || $revision === null) {
                continue;
            }

            $curriculum = $this->parseSnapshotCurriculum($revision);
            $flatLessons = $curriculum['flat_lessons'];
            $lessonsById = $curriculum['lessons_by_id'];
            $totalLessons = count($flatLessons);

            /** @var Collection<int, LessonProgress> $progressByLesson */
            $progressByLesson = $enrollment->progress->keyBy('lesson_id');

            $completedLessons = 0;
            $latestAccessedProgress = null;

            foreach ($lessonsById as $lessonId => $lessonSnapshot) {
                $record = $progressByLesson->get($lessonId);
                if ($record === null) {
                    continue;
                }

                if ($record->is_completed) {
                    $completedLessons++;
                }

                if ($record->last_accessed_at !== null
                    && ($latestAccessedProgress === null
                        || $record->last_accessed_at->greaterThan($latestAccessedProgress->last_accessed_at))) {
                    $latestAccessedProgress = $record;
                }
            }

            $progressPercent = $totalLessons > 0
                ? (int) round(($completedLessons / $totalLessons) * 100)
                : 0;

            $isCompleted = $totalLessons > 0 && $completedLessons >= $totalLessons;
            $resumeLesson = $this->resolveResumeLesson($flatLessons, $lessonsById, $progressByLesson, $latestAccessedProgress);

            $lastActivityAt = $latestAccessedProgress?->last_accessed_at
                ?? $enrollment->started_at
                ?? $enrollment->enrolled_at;

            $thumbnail = is_string($revision->thumbnail) && $revision->thumbnail !== ''
                ? $revision->thumbnail
                : null;

            $items[] = [
                'course' => $course,
                'slug' => $course->slug,
                'title' => $revision->title,
                'level' => $revision->level,
                'instructor_name' => $course->instructor?->name ?? 'Giảng viên Learnova',
                'has_managed_thumbnail' => is_string($thumbnail) && CourseThumbnailStorage::isManagedPath($thumbnail),
                'is_blocked' => $course->blocked_at !== null,
                'is_unpublished' => $course->status === 'unpublished',
                'grant_source' => $enrollment->grant?->source ?? 'paid',
                'enrolled_at' => $enrollment->enrolled_at,
                'started_at' => $enrollment->started_at,
                'last_activity_at' => $lastActivityAt,
                'completed_lessons' => $completedLessons,
                'total_lessons' => $totalLessons,
                'progress_percent' => $progressPercent,
                'is_completed' => $isCompleted,
                'resume_lesson_id' => $resumeLesson['lesson_id'] ?? null,
                'resume_lesson_title' => $resumeLesson['title'] ?? null,
                'resume_lesson_duration' => $resumeLesson['duration'] ?? 0,
            ];
        }

        usort($items, static function (array $left, array $right): int {
            /** @var CarbonImmutable|null $leftAt */
            $leftAt = $left['last_activity_at'];
            /** @var CarbonImmutable|null $rightAt */
            $rightAt = $right['last_activity_at'];

            if ($leftAt === null && $rightAt === null) {
                return 0;
            }
            if ($leftAt === null) {
                return 1;
            }
            if ($rightAt === null) {
                return -1;
            }

            return $rightAt->getTimestamp() <=> $leftAt->getTimestamp();
        });

        $completedCount = 0;
        $inProgressCount = 0;
        $continueCourse = null;

        foreach ($items as $item) {
            if ($item['is_completed']) {
                $completedCount++;
            } else {
                $inProgressCount++;
            }

            if ($continueCourse === null && ! $item['is_blocked'] && ! $item['is_completed']) {
                $continueCourse = $item;
            }
        }

        if ($continueCourse === null) {
            foreach ($items as $item) {
                if (! $item['is_blocked']) {
                    $continueCourse = $item;
                    break;
                }
            }
        }

        $filtered = array_values(array_filter($items, static function (array $item) use ($normalizedFilter): bool {
            return match ($normalizedFilter) {
                'completed' => $item['is_completed'],
                'in_progress' => ! $item['is_completed'],
                default => true,
            };
        }));

        return [
            'filter' => $normalizedFilter,
            'counts' => [
                'total' => count($items),
                'in_progress' => $inProgressCount,
                'completed' => $completedCount,
            ],
            'continue_course' => $continueCourse,
            'courses' => $filtered,
        ];
    }

    /**
     * Load the learning workspace view data for an authorized learner.
     * Sets enrollments.started_at on first learning access (idempotent).
     *
     * @return array<string, mixed>
     */
    public function loadLessonPage(User $user, Course $course, ?int $requestedLessonId = null): array
    {
        $course->loadMissing([
            'publishedRevision:id,course_id,version_no,title,category_id,level,thumbnail,content_snapshot,created_at',
            'instructor:id,name',
            'category:id,name',
        ]);

        $revision = $course->publishedRevision;
        abort_if($revision === null, 404);

        $enrollment = Enrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->with('grant:id,enrollment_id,revoked_at,source')
            ->first();

        if ($enrollment === null || $enrollment->grant === null || $enrollment->grant->revoked_at !== null) {
            throw new AccessDeniedHttpException('Bạn không có quyền học khóa học này.');
        }

        if ($enrollment->started_at === null) {
            $now = CarbonImmutable::now();
            Enrollment::query()
                ->whereKey($enrollment->id)
                ->whereNull('started_at')
                ->update([
                    'started_at' => $now,
                    'updated_at' => $now,
                ]);
            $enrollment->started_at = $now;
        }

        $curriculum = $this->parseSnapshotCurriculum($revision);
        $flatLessons = $curriculum['flat_lessons'];
        $lessonsById = $curriculum['lessons_by_id'];
        $totalLessons = count($flatLessons);

        /** @var Collection<int, LessonProgress> $progressByLesson */
        $progressByLesson = LessonProgress::query()
            ->where('enrollment_id', $enrollment->id)
            ->get()
            ->keyBy('lesson_id');

        $completedIds = [];
        $latestAccessedProgress = null;

        foreach ($lessonsById as $lessonId => $lessonData) {
            $record = $progressByLesson->get($lessonId);
            if ($record === null) {
                continue;
            }

            if ($record->is_completed) {
                $completedIds[$lessonId] = true;
            }

            if ($record->last_accessed_at !== null
                && ($latestAccessedProgress === null
                    || $record->last_accessed_at->greaterThan($latestAccessedProgress->last_accessed_at))) {
                $latestAccessedProgress = $record;
            }
        }

        if ($requestedLessonId !== null) {
            if (! isset($lessonsById[$requestedLessonId])) {
                abort(404);
            }
            $currentLesson = $lessonsById[$requestedLessonId];
        } else {
            $currentLesson = $this->resolveResumeLesson($flatLessons, $lessonsById, $progressByLesson, $latestAccessedProgress);
        }

        $previousLesson = null;
        $nextLesson = null;

        if ($currentLesson !== null) {
            foreach ($flatLessons as $index => $lesson) {
                if ($lesson['lesson_id'] === $currentLesson['lesson_id']) {
                    $previousLesson = $flatLessons[$index - 1] ?? null;
                    $nextLesson = $flatLessons[$index + 1] ?? null;
                    break;
                }
            }
        }

        $currentProgress = $currentLesson !== null
            ? $progressByLesson->get($currentLesson['lesson_id'])
            : null;

        $videoSource = null;
        $videoError = null;
        $documents = [];

        if ($currentLesson !== null) {
            $documents = $this->mediaAccess->documentSummaries($currentLesson);

            if ($currentLesson['media_type'] === 'video') {
                try {
                    $videoSource = $this->mediaAccess->issueVideoSource($course, $revision, $currentLesson);
                } catch (MediaDeliveryUnavailableException $exception) {
                    $videoError = $exception->getMessage();
                }
            }
        }

        $completedLessonsCount = count($completedIds);
        $progressPercent = $totalLessons > 0
            ? (int) round(($completedLessonsCount / $totalLessons) * 100)
            : 0;

        $sections = array_map(static function (array $section) use ($completedIds, $currentLesson): array {
            $sectionCompleted = 0;
            $lessons = array_map(static function (array $lesson) use ($completedIds, $currentLesson, &$sectionCompleted): array {
                $done = isset($completedIds[$lesson['lesson_id']]);
                if ($done) {
                    $sectionCompleted++;
                }

                return [
                    'lesson_id' => $lesson['lesson_id'],
                    'section_number' => $lesson['section_number'],
                    'lesson_number' => $lesson['lesson_number'],
                    'title' => $lesson['title'],
                    'media_type' => $lesson['media_type'],
                    'duration' => $lesson['duration'],
                    'is_completed' => $done,
                    'is_current' => $currentLesson !== null && $currentLesson['lesson_id'] === $lesson['lesson_id'],
                ];
            }, $section['lessons']);

            return [
                'section_id' => $section['section_id'],
                'section_number' => $section['section_number'],
                'title' => $section['title'],
                'completed_count' => $sectionCompleted,
                'total_count' => count($lessons),
                'has_current' => $currentLesson !== null && $currentLesson['section_id'] === $section['section_id'],
                'lessons' => $lessons,
            ];
        }, $curriculum['sections']);

        return [
            'course' => $course,
            'revision' => $revision,
            'course_title' => $revision->title,
            'instructor_name' => $course->instructor?->name ?? 'Giảng viên Learnova',
            'is_unpublished' => $course->status === 'unpublished',
            'sections' => $sections,
            'current_lesson' => $currentLesson,
            'previous_lesson' => $previousLesson,
            'next_lesson' => $nextLesson,
            'documents' => $documents,
            'video_source' => $videoSource,
            'video_error' => $videoError,
            'progress' => [
                'completed_lessons' => $completedLessonsCount,
                'total_lessons' => $totalLessons,
                'progress_percent' => $progressPercent,
            ],
            'current_progress' => [
                'last_position_seconds' => (int) ($currentProgress?->last_position_seconds ?? 0),
                'is_completed' => (bool) ($currentProgress?->is_completed ?? false),
                'completed_at' => $currentProgress?->completed_at?->toIso8601String(),
                'last_accessed_at' => $currentProgress?->last_accessed_at?->toIso8601String(),
            ],
            'requires_video_watch' => $currentLesson !== null && $this->requiresVideoWatchThreshold($currentLesson),
            'video_completion_threshold' => self::VIDEO_COMPLETION_THRESHOLD,
            'heartbeat_seconds' => max(5, (int) config('course-basic.lesson_progress_heartbeat_seconds', 15)),
        ];
    }

    /**
     * Resolve and validate lesson membership in the course's current published revision snapshot.
     *
     * @return array{revision: CourseRevision, lesson: array<string, mixed>}
     */
    public function resolveLessonSnapshotForMedia(Course $course, int $lessonId, ?int $expectedRevisionId = null): array
    {
        $revision = $course->publishedRevision()->first();
        abort_if($revision === null, 404);

        if ($expectedRevisionId !== null && (int) $revision->id !== $expectedRevisionId) {
            throw new StaleCourseRevisionException((int) $revision->id);
        }

        $curriculum = $this->parseSnapshotCurriculum($revision);
        if (! isset($curriculum['lessons_by_id'][$lessonId])) {
            abort(404);
        }

        return [
            'revision' => $revision,
            'lesson' => $curriculum['lessons_by_id'][$lessonId],
        ];
    }

    /**
     * Record playback position heartbeat for an authorized learner.
     * Never alters completion status (MVP §4 & §11, ck_lesson_progress_1).
     *
     * @return array{
     *     lesson_id: int,
     *     revision_id: int,
     *     last_position_seconds: int,
     *     last_accessed_at: string,
     *     is_completed: bool
     * }
     */
    public function saveProgress(
        User $user,
        Course $course,
        int $lessonId,
        int $revisionId,
        int $positionSeconds,
    ): array {
        $safePosition = max(0, min(86400, $positionSeconds));

        return DB::transaction(function () use ($user, $course, $lessonId, $revisionId, $safePosition): array {
            [$lockedCourse, $revision, $enrollment] = $this->lockAndValidateMutationContext($user, $course, $lessonId, $revisionId);
            $now = CarbonImmutable::now();

            if ($enrollment->started_at === null) {
                $enrollment->started_at = $now;
                $enrollment->save();
            }

            $progress = LessonProgress::query()
                ->where('enrollment_id', $enrollment->id)
                ->where('lesson_id', $lessonId)
                ->lockForUpdate()
                ->first();

            if ($progress === null) {
                $progress = new LessonProgress;
                $progress->forceFill([
                    'enrollment_id' => $enrollment->id,
                    'lesson_id' => $lessonId,
                    'is_completed' => false,
                    'completed_at' => null,
                    'completion_method' => null,
                    'completed_revision_id' => null,
                ]);
            }

            $progress->forceFill([
                'last_position_seconds' => $safePosition,
                'last_accessed_at' => $now,
                'last_revision_id' => $revision->id,
            ]);
            $progress->save();

            return [
                'lesson_id' => $lessonId,
                'revision_id' => (int) $revision->id,
                'last_position_seconds' => (int) $progress->last_position_seconds,
                'last_accessed_at' => $now->toIso8601String(),
                'is_completed' => (bool) $progress->is_completed,
            ];
        });
    }

    /**
     * Mark a lesson as completed (completion_method = 'manual', idempotent completed_at + AuditLog).
     * Video lessons require at least 90% playback progress or reaching video end before first completion.
     *
     * @return array{
     *     lesson_id: int,
     *     revision_id: int,
     *     is_completed: bool,
     *     completed_at: string,
     *     completion_method: string,
     *     completed_lessons: int,
     *     total_lessons: int,
     *     progress_percent: int
     * }
     */
    public function markLessonCompleted(
        User $user,
        Course $course,
        int $lessonId,
        int $revisionId,
        ?float $watchedSeconds = null,
        ?float $durationSeconds = null,
        bool $videoEnded = false,
    ): array {
        return DB::transaction(function () use ($user, $course, $lessonId, $revisionId, $watchedSeconds, $durationSeconds, $videoEnded): array {
            [$lockedCourse, $revision, $enrollment, $curriculum] = $this->lockAndValidateMutationContext($user, $course, $lessonId, $revisionId);
            $lesson = $curriculum['lessons_by_id'][$lessonId];
            $now = CarbonImmutable::now();

            $progress = LessonProgress::query()
                ->where('enrollment_id', $enrollment->id)
                ->where('lesson_id', $lessonId)
                ->lockForUpdate()
                ->first();

            $wasCompleted = (bool) ($progress?->is_completed ?? false);

            if (! $wasCompleted && $this->requiresVideoWatchThreshold($lesson)) {
                $savedPosition = (float) ($progress?->last_position_seconds ?? 0);
                $effectiveWatched = max((float) ($watchedSeconds ?? 0.0), $savedPosition);
                $hasReachedThreshold = $durationSeconds !== null
                    && $durationSeconds > 0
                    && ($effectiveWatched / $durationSeconds) >= (self::VIDEO_COMPLETION_THRESHOLD - 1e-6);

                if (! $videoEnded && ! $hasReachedThreshold) {
                    throw ValidationException::withMessages([
                        'watched_seconds' => 'Bạn cần xem ít nhất 90% video để hoàn thành bài học.',
                    ]);
                }
            }

            if ($enrollment->started_at === null) {
                $enrollment->started_at = $now;
                $enrollment->save();
            }

            if ($progress === null) {
                $progress = new LessonProgress;
                $progress->forceFill([
                    'enrollment_id' => $enrollment->id,
                    'lesson_id' => $lessonId,
                    'last_position_seconds' => 0,
                ]);
            }

            if (! $wasCompleted) {
                $recordedPosition = (int) $progress->last_position_seconds;
                if ($videoEnded && $durationSeconds !== null && $durationSeconds > 0) {
                    $recordedPosition = max($recordedPosition, min(86400, (int) floor($durationSeconds)));
                } elseif ($watchedSeconds !== null && $watchedSeconds > 0) {
                    $boundedWatched = ($durationSeconds !== null && $durationSeconds > 0)
                        ? min($watchedSeconds, $durationSeconds)
                        : $watchedSeconds;
                    $recordedPosition = max($recordedPosition, min(86400, (int) floor($boundedWatched)));
                }

                $progress->forceFill([
                    'is_completed' => true,
                    'completed_at' => $now,
                    'completion_method' => 'manual',
                    'completed_revision_id' => $revision->id,
                    'last_position_seconds' => $recordedPosition,
                    'last_accessed_at' => $now,
                    'last_revision_id' => $revision->id,
                ]);
                $progress->save();

                $audit = new AuditLog;
                $audit->forceFill([
                    'actor_id' => $user->id,
                    'subject_user_id' => $user->id,
                    'course_id' => $lockedCourse->id,
                    'revision_id' => $revision->id,
                    'enrollment_id' => $enrollment->id,
                    'lesson_id' => $lessonId,
                    'action' => 'lesson.completed',
                    'idempotency_key' => 'lesson.completed:'.$enrollment->id.':'.$lessonId,
                    'after_data' => [
                        'enrollment_id' => (string) $enrollment->id,
                        'lesson_id' => (string) $lessonId,
                        'completion_method' => 'manual',
                        'completed_revision_id' => (string) $revision->id,
                    ],
                    'occurred_at' => $now,
                ]);
                $audit->save();
            } else {
                // Keep original completed_at, completion_method, and completed_revision_id immutable.
                $progress->forceFill([
                    'last_accessed_at' => $now,
                    'last_revision_id' => $revision->id,
                ]);
                $progress->save();
            }

            $lessonIds = array_keys($curriculum['lessons_by_id']);
            $totalLessons = count($lessonIds);
            $completedLessons = $totalLessons > 0
                ? LessonProgress::query()
                    ->where('enrollment_id', $enrollment->id)
                    ->whereIn('lesson_id', $lessonIds)
                    ->where('is_completed', true)
                    ->count()
                : 0;

            $progressPercent = $totalLessons > 0
                ? (int) round(($completedLessons / $totalLessons) * 100)
                : 0;

            return [
                'lesson_id' => $lessonId,
                'revision_id' => (int) $revision->id,
                'is_completed' => true,
                'completed_at' => $progress->completed_at->toIso8601String(),
                'completion_method' => (string) $progress->completion_method,
                'completed_lessons' => $completedLessons,
                'total_lessons' => $totalLessons,
                'progress_percent' => $progressPercent,
            ];
        });
    }

    /**
     * Determine whether a snapshot lesson requires reaching the 90% video playback threshold before completion.
     *
     * @param  array<string, mixed>  $lesson
     */
    private function requiresVideoWatchThreshold(array $lesson): bool
    {
        if (($lesson['media_type'] ?? 'text') !== 'video') {
            return false;
        }

        $assets = is_array($lesson['assets'] ?? null) ? $lesson['assets'] : [];

        foreach ($assets as $asset) {
            if (is_array($asset) && ($asset['kind'] ?? null) === 'video') {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse immutable publishedRevision.content_snapshot defensively into structured curriculum arrays.
     *
     * @return array{
     *     sections: list<array<string, mixed>>,
     *     flat_lessons: list<array<string, mixed>>,
     *     lessons_by_id: array<int, array<string, mixed>>
     * }
     */
    public function parseSnapshotCurriculum(CourseRevision $revision): array
    {
        $snapshot = is_array($revision->content_snapshot) ? $revision->content_snapshot : [];
        $rawSections = is_array($snapshot['sections'] ?? null) ? $snapshot['sections'] : [];

        $sections = [];
        $flatLessons = [];
        $lessonsById = [];

        foreach ($rawSections as $sectionIndex => $rawSection) {
            if (! is_array($rawSection)) {
                continue;
            }

            $sectionId = (int) ($rawSection['section_id'] ?? 0);
            $sectionNumber = $sectionIndex + 1;
            $sectionTitle = (string) ($rawSection['title'] ?? 'Chương '.$sectionNumber);
            $rawLessons = is_array($rawSection['lessons'] ?? null) ? $rawSection['lessons'] : [];
            $sectionLessons = [];

            foreach ($rawLessons as $lessonIndex => $rawLesson) {
                if (! is_array($rawLesson)) {
                    continue;
                }

                $lessonId = (int) ($rawLesson['lesson_id'] ?? 0);
                if ($lessonId <= 0) {
                    continue;
                }

                $lessonNumber = $lessonIndex + 1;
                $lessonItem = [
                    'lesson_id' => $lessonId,
                    'section_id' => $sectionId,
                    'section_title' => $sectionTitle,
                    'section_number' => $sectionNumber,
                    'lesson_number' => $lessonNumber,
                    'title' => (string) ($rawLesson['title'] ?? 'Bài học '.$lessonNumber),
                    'content' => is_string($rawLesson['content'] ?? null) ? $rawLesson['content'] : null,
                    'media_type' => ($rawLesson['media_type'] ?? 'text') === 'video' ? 'video' : 'text',
                    'duration' => max(0, (int) ($rawLesson['duration'] ?? 0)),
                    'order_index' => (int) ($rawLesson['order_index'] ?? $lessonNumber),
                    'assets' => is_array($rawLesson['assets'] ?? null) ? $rawLesson['assets'] : [],
                ];

                $sectionLessons[] = $lessonItem;
                $flatLessons[] = $lessonItem;
                $lessonsById[$lessonId] = $lessonItem;
            }

            $sections[] = [
                'section_id' => $sectionId,
                'section_number' => $sectionNumber,
                'title' => $sectionTitle,
                'description' => is_string($rawSection['description'] ?? null) ? $rawSection['description'] : null,
                'order_index' => (int) ($rawSection['order_index'] ?? $sectionNumber),
                'lessons' => $sectionLessons,
            ];
        }

        return [
            'sections' => $sections,
            'flat_lessons' => $flatLessons,
            'lessons_by_id' => $lessonsById,
        ];
    }

    /**
     * Lock course + enrollment inside an active DB transaction and re-verify entitlement, revision, and lesson membership.
     *
     * @return array{0: Course, 1: CourseRevision, 2: Enrollment, 3: array{sections: list<array<string, mixed>>, flat_lessons: list<array<string, mixed>>, lessons_by_id: array<int, array<string, mixed>>}}
     */
    private function lockAndValidateMutationContext(User $user, Course $course, int $lessonId, int $revisionId): array
    {
        $lockedCourse = Course::query()
            ->whereKey($course->id)
            ->sharedLock()
            ->first();

        if ($lockedCourse === null || $lockedCourse->trashed() || $lockedCourse->published_revision_id === null) {
            abort(404);
        }

        if ($lockedCourse->blocked_at !== null) {
            throw new AccessDeniedHttpException('Khóa học này hiện đang bị tạm khóa và không thể truy cập.');
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $lockedCourse->id)
            ->lockForUpdate()
            ->first();

        if ($enrollment === null) {
            throw new AccessDeniedHttpException('Bạn chưa có quyền học khóa học này.');
        }

        $grant = $enrollment->grant()->lockForUpdate()->first();
        if ($grant === null || $grant->revoked_at !== null) {
            throw new AccessDeniedHttpException('Quyền học của bạn cho khóa học này hiện đã bị thu hồi.');
        }

        if ((int) $lockedCourse->published_revision_id !== $revisionId) {
            throw new StaleCourseRevisionException((int) $lockedCourse->published_revision_id);
        }

        $revision = $lockedCourse->publishedRevision()->first();
        abort_if($revision === null, 404);

        $curriculum = $this->parseSnapshotCurriculum($revision);
        if (! isset($curriculum['lessons_by_id'][$lessonId])) {
            abort(404);
        }

        return [$lockedCourse, $revision, $enrollment, $curriculum];
    }

    /**
     * Determine the best lesson to resume (most recently accessed -> first incomplete -> first lesson).
     *
     * @param  list<array<string, mixed>>  $flatLessons
     * @param  array<int, array<string, mixed>>  $lessonsById
     * @param  Collection<int, LessonProgress>  $progressByLesson
     * @return array<string, mixed>|null
     */
    private function resolveResumeLesson(
        array $flatLessons,
        array $lessonsById,
        Collection $progressByLesson,
        ?LessonProgress $latestAccessedProgress,
    ): ?array {
        if ($flatLessons === []) {
            return null;
        }

        if ($latestAccessedProgress !== null && isset($lessonsById[$latestAccessedProgress->lesson_id])) {
            return $lessonsById[$latestAccessedProgress->lesson_id];
        }

        foreach ($flatLessons as $lesson) {
            $record = $progressByLesson->get($lesson['lesson_id']);
            if ($record === null || ! $record->is_completed) {
                return $lesson;
            }
        }

        return $flatLessons[0];
    }
}
