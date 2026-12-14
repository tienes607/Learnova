<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\LessonAsset;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CoursePublicationService
{
    public function __construct(
        private readonly CourseGovernance $governance,
    ) {}

    /**
     * Evaluate preflight checklist items for an instructor course before submitting for Admin review.
     * Required checks mirror CourseGovernance::assertPublishContentReadiness() and assertValidPricing().
     *
     * @return array{
     *     can_submit: bool,
     *     blocking_messages: list<string>,
     *     items: list<array{key: string, label: string, detail: string, passed: bool, required: bool}>,
     *     stats: array{sections: int, lessons: int, video_lessons: int, text_lessons: int, total_duration_minutes: int}
     * }
     */
    public function evaluatePreflight(Course $course): array
    {
        $course->loadMissing('category:id,name');

        $sections = $course->sections()
            ->whereNull('archived_at')
            ->with([
                'lessons' => fn ($query) => $query->whereNull('archived_at')->orderBy('order_index'),
                'lessons.assets' => fn ($query) => $query->whereNull('archived_at')->orderBy('order_index'),
            ])
            ->orderBy('order_index')
            ->get();

        $totalSections = $sections->count();
        $totalLessons = 0;
        $videoLessons = 0;
        $textLessons = 0;
        $totalDurationMinutes = 0;
        $emptySectionTitles = [];
        $incompleteLessonTitles = [];

        foreach ($sections as $section) {
            if ($section->lessons->isEmpty()) {
                $emptySectionTitles[] = $section->title;

                continue;
            }

            foreach ($section->lessons as $lesson) {
                $totalLessons++;
                $totalDurationMinutes += max(0, (int) $lesson->duration);

                if ($lesson->media_type === 'video') {
                    $videoLessons++;
                    $hasVideo = $lesson->assets->contains(
                        fn (LessonAsset $asset): bool => $asset->kind === 'video'
                    );
                    if (! $hasVideo) {
                        $incompleteLessonTitles[] = $lesson->title.' (thiếu tệp video)';
                    }
                } else {
                    $textLessons++;
                    if (trim((string) $lesson->content) === '') {
                        $incompleteLessonTitles[] = $lesson->title.' (thiếu nội dung văn bản)';
                    }
                }
            }
        }

        // 1. Basic info (title required; description/objectives recommended)
        $hasTitle = trim((string) $course->title) !== '';
        $hasDescription = trim((string) $course->description) !== '';
        $hasObjectives = trim((string) $course->objectives) !== '';
        $basicInfoDetail = match (true) {
            ! $hasTitle => 'Cần nhập tên khóa học trước khi gửi duyệt.',
            $hasDescription && $hasObjectives => 'Tên khóa học, mô tả chi tiết và mục tiêu học tập đã đầy đủ.',
            default => 'Tên khóa học đã sẵn sàng (khuyến nghị bổ sung mô tả chi tiết và mục tiêu học tập để duyệt nhanh hơn).',
        };

        // 2. Thumbnail (recommended, non-blocking per Course Basic nullable thumbnail contract)
        $hasThumbnail = is_string($course->thumbnail) && CourseThumbnailStorage::isManagedPath($course->thumbnail);
        $thumbnailDetail = $hasThumbnail
            ? 'Đã tải lên ảnh đại diện lưu trữ riêng tư hợp lệ.'
            : 'Chưa có ảnh đại diện (không bắt buộc, khuyến nghị tải ảnh JPG/PNG/WebP ≤ 512 KB).';

        // 3. Curriculum & lessons readiness (strictly aligned with CourseGovernance)
        $curriculumPassed = $totalSections > 0
            && $totalLessons > 0
            && $emptySectionTitles === []
            && $incompleteLessonTitles === [];

        if ($totalSections === 0) {
            $curriculumDetail = 'Cần tạo ít nhất 1 chương học trong bước Nội dung & bài học.';
        } elseif ($emptySectionTitles !== []) {
            $curriculumDetail = 'Có chương chưa có bài học: '.implode(', ', array_slice($emptySectionTitles, 0, 2)).'.';
        } elseif ($incompleteLessonTitles !== []) {
            $curriculumDetail = 'Có bài học chưa đủ nội dung: '.implode(', ', array_slice($incompleteLessonTitles, 0, 2)).'.';
        } else {
            $curriculumDetail = sprintf(
                '%d chương · %d bài học (%d video, %d bài đọc) · tổng %d phút.',
                $totalSections,
                $totalLessons,
                $videoLessons,
                $textLessons,
                $totalDurationMinutes,
            );
        }

        // 4. Pricing & Category (strict VND integer pricing + existing category)
        $pricingValid = $this->hasValidPricing($course);
        $hasCategory = $course->category !== null;
        $pricingCategoryPassed = $hasCategory && $pricingValid;

        if (! $hasCategory) {
            $pricingCategoryDetail = 'Cần chọn danh mục hợp lệ cho khóa học.';
        } elseif (! $pricingValid) {
            $pricingCategoryDetail = 'Giá bán hoặc giá khuyến mãi chưa hợp lệ (phải là số nguyên VND và giá giảm nhỏ hơn giá gốc).';
        } else {
            $priceSummary = $course->sale_price !== null
                ? Course::formatVnd($course->sale_price).' (gốc '.Course::formatVnd($course->price).')'
                : Course::formatVnd($course->price);
            $pricingCategoryDetail = sprintf('Danh mục: %s · Giá bán: %s.', $course->category->name, $priceSummary);
        }

        $items = [
            [
                'key' => 'basic_info',
                'label' => 'Thông tin, mô tả và mục tiêu đầy đủ',
                'detail' => $basicInfoDetail,
                'passed' => $hasTitle,
                'required' => true,
            ],
            [
                'key' => 'thumbnail',
                'label' => 'Thumbnail phù hợp nội dung',
                'detail' => $thumbnailDetail,
                'passed' => $hasThumbnail,
                'required' => false,
            ],
            [
                'key' => 'curriculum',
                'label' => $totalLessons > 0
                    ? sprintf('%d bài học có nội dung và thời lượng', $totalLessons)
                    : 'Chương và bài học có nội dung đầy đủ',
                'detail' => $curriculumDetail,
                'passed' => $curriculumPassed,
                'required' => true,
            ],
            [
                'key' => 'pricing_category',
                'label' => 'Giá bán và danh mục đã thiết lập',
                'detail' => $pricingCategoryDetail,
                'passed' => $pricingCategoryPassed,
                'required' => true,
            ],
        ];

        $blockingMessages = [];
        foreach ($items as $item) {
            if ($item['required'] && ! $item['passed']) {
                $blockingMessages[] = $item['detail'];
            }
        }

        return [
            'can_submit' => $blockingMessages === [],
            'blocking_messages' => $blockingMessages,
            'items' => $items,
            'stats' => [
                'sections' => $totalSections,
                'lessons' => $totalLessons,
                'video_lessons' => $videoLessons,
                'text_lessons' => $textLessons,
                'total_duration_minutes' => $totalDurationMinutes,
            ],
        ];
    }

    /**
     * Build the complete publication view state for the instructor's Step 3 screen.
     *
     * @return array<string, mixed>
     */
    public function buildPublicationViewData(Course $course): array
    {
        $course->loadMissing([
            'category:id,name',
            'publishedRevision:id,course_id,version_no,title,created_at',
        ]);

        $submissions = $course->submissions()
            ->with([
                'revision:id,course_id,version_no,source_edit_version,created_at',
                'reviewer:id,name',
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        /** @var CourseSubmission|null $pendingSubmission */
        $pendingSubmission = $submissions->firstWhere('status', 'pending');
        /** @var CourseSubmission|null $latestSubmission */
        $latestSubmission = $submissions->first();

        $preflight = $this->evaluatePreflight($course);

        $firstPreviewLesson = $course->lessons()
            ->whereNull('archived_at')
            ->whereHas('section', fn ($query) => $query->whereNull('archived_at'))
            ->orderBy('section_id')
            ->orderBy('order_index')
            ->first(['id', 'course_id']);

        $displayState = match (true) {
            $course->blocked_at !== null => 'blocked',
            $pendingSubmission !== null => 'pending',
            $latestSubmission !== null && $latestSubmission->status === 'rejected' => 'rejected',
            $course->status === 'published' => 'published',
            $course->status === 'unpublished' => 'unpublished',
            default => 'draft',
        };

        $canSubmitAction = $course->blocked_at === null
            && $pendingSubmission === null
            && $preflight['can_submit'];

        return [
            'course' => $course,
            'display_state' => $displayState,
            'preflight' => $preflight,
            'pending_submission' => $pendingSubmission,
            'latest_submission' => $latestSubmission,
            'submissions' => $submissions,
            'published_revision' => $course->publishedRevision,
            'can_submit' => $canSubmitAction,
            'first_preview_lesson_id' => $firstPreviewLesson?->id,
        ];
    }

    /**
     * Submit an immutable CourseRevision snapshot for Admin approval (SQ-MVP-03).
     * Never alters courses.status or courses.published_revision_id.
     */
    public function submit(User $actor, Course $course, int $expectedContentVersion): CourseSubmission
    {
        return DB::transaction(function () use ($actor, $course, $expectedContentVersion): CourseSubmission {
            $freshCourse = Course::query()
                ->whereKey($course->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($freshCourse === null || (string) $freshCourse->instructor_id !== (string) $actor->id) {
                abort(404);
            }

            if ($freshCourse->blocked_at !== null) {
                abort(403, 'Khóa học đang bị tạm khóa nên không thể gửi xét duyệt.');
            }

            if ((int) $freshCourse->content_version !== $expectedContentVersion) {
                abort(409, 'Dữ liệu khóa học đã được thay đổi ở phiên khác. Vui lòng tải lại trang trước khi gửi duyệt.');
            }

            $hasPending = CourseSubmission::query()
                ->where('course_id', $freshCourse->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();

            if ($hasPending) {
                abort(409, 'Khóa học hiện đang có bản gửi chờ quản trị viên xét duyệt.');
            }

            $preflight = $this->evaluatePreflight($freshCourse);
            if (! $preflight['can_submit']) {
                throw ValidationException::withMessages([
                    'publication' => $preflight['blocking_messages'][0] ?? 'Khóa học chưa đủ điều kiện gửi xét duyệt.',
                ]);
            }

            $snapshot = $this->governance->buildContentSnapshot($freshCourse);
            $envelope = [
                'title' => $freshCourse->title,
                'category_id' => (string) $freshCourse->category_id,
                'level' => $freshCourse->level,
                'thumbnail' => $freshCourse->thumbnail,
                'content_snapshot' => $snapshot,
            ];

            $snapshotHash = hash(
                'sha256',
                json_encode($this->canonicalize($envelope), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            );

            $now = CarbonImmutable::now();
            $nextVersion = ((int) CourseRevision::query()
                ->where('course_id', $freshCourse->id)
                ->lockForUpdate()
                ->max('version_no')) + 1;

            $revision = new CourseRevision;
            $revision->forceFill([
                'course_id' => $freshCourse->id,
                'version_no' => $nextVersion,
                'source_edit_version' => max(1, (int) $freshCourse->content_version),
                'title' => $freshCourse->title,
                'category_id' => $freshCourse->category_id,
                'level' => $freshCourse->level,
                'thumbnail' => $freshCourse->thumbnail,
                'content_snapshot' => $snapshot,
                'snapshot_hash' => $snapshotHash,
                'created_by' => $actor->id,
                'created_at' => $now,
            ]);
            $revision->saveOrFail();

            $submission = new CourseSubmission;
            $submission->forceFill([
                'course_id' => $freshCourse->id,
                'revision_id' => $revision->id,
                'submitted_by' => $actor->id,
                'status' => 'pending',
                'submitted_at' => $now,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'reason' => null,
            ]);
            $submission->saveOrFail();

            $audit = new AuditLog;
            $audit->forceFill([
                'actor_id' => $actor->id,
                'subject_user_id' => $actor->id,
                'course_id' => $freshCourse->id,
                'revision_id' => $revision->id,
                'submission_id' => $submission->id,
                'action' => 'course.submitted',
                'idempotency_key' => 'course.submitted:'.$submission->id,
                'after_data' => [
                    'course_id' => (string) $freshCourse->id,
                    'revision_id' => (string) $revision->id,
                    'version_no' => $revision->version_no,
                    'submission_id' => (string) $submission->id,
                    'status' => 'pending',
                ],
                'occurred_at' => $now,
            ]);
            $audit->saveOrFail();

            return $submission->fresh(['revision']);
        });
    }

    private function hasValidPricing(Course $course): bool
    {
        $price = (float) $course->price;
        if ($price < 0 || fmod($price, 1.0) !== 0.0) {
            return false;
        }

        if ($course->sale_price !== null) {
            $salePrice = (float) $course->sale_price;
            if ($salePrice <= 0 || $salePrice >= $price || fmod($salePrice, 1.0) !== 0.0) {
                return false;
            }
        }

        return true;
    }

    private function canonicalize(mixed $value): mixed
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
}
