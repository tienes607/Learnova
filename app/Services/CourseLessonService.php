<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class CourseLessonService
{
    public function __construct(private LessonAssetStorage $storage) {}

    /**
     * @param  array{title: string, duration: int, content?: ?string}  $data
     */
    public function create(
        User $actor,
        Course $course,
        int $sectionId,
        array $data,
        ?UploadedFile $videoFile,
        ?UploadedFile $documentFile,
        int $expectedContentVersion,
    ): Lesson {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        $uploadedAssets = [];

        try {
            $videoMeta = null;
            if ($videoFile !== null) {
                $videoMeta = $this->storage->store($videoFile, (int) $course->id, 'video');
                $uploadedAssets[] = $videoMeta;
            }

            $documentMeta = null;
            if ($documentFile !== null) {
                $documentMeta = $this->storage->store($documentFile, (int) $course->id, 'document');
                $uploadedAssets[] = $documentMeta;
            }

            return DB::transaction(function () use (
                $actor,
                $course,
                $sectionId,
                $data,
                $videoMeta,
                $documentMeta,
                $expectedContentVersion,
            ): Lesson {
                $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

                $section = Section::query()
                    ->where('course_id', $lockedCourse->id)
                    ->whereKey($sectionId)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->first();

                abort_if($section === null, 404, 'Không tìm thấy chương trong khóa học này.');

                $maxOrder = (int) (Lesson::query()
                    ->where('section_id', $section->id)
                    ->lockForUpdate()
                    ->max('order_index') ?? 0);

                $lesson = new Lesson;
                $lesson->course()->associate($lockedCourse);
                $lesson->section()->associate($section);
                $lesson->title = trim($data['title']);
                $lesson->content = isset($data['content']) && trim((string) $data['content']) !== ''
                    ? trim((string) $data['content'])
                    : null;
                $lesson->duration = max(0, (int) $data['duration']);
                $lesson->media_type = $videoMeta !== null ? 'video' : 'text';
                $lesson->order_index = $maxOrder + 1;
                $lesson->saveOrFail();

                $assetOrder = 1;
                if ($videoMeta !== null) {
                    $this->persistAsset($lesson, 'video', $videoMeta, $assetOrder);
                    $assetOrder++;
                }

                if ($documentMeta !== null) {
                    $this->persistAsset($lesson, 'document', $documentMeta, $assetOrder);
                }

                $this->bumpContentVersion($lockedCourse);

                return $lesson;
            }, 1);
        } catch (Throwable $exception) {
            foreach ($uploadedAssets as $meta) {
                $this->discardUnreferencedUpload($meta['storage_disk'], $meta['object_key']);
            }

            throw $exception;
        }
    }

    /**
     * @param  array{title: string, duration: int, content?: ?string, section_id: int}  $data
     */
    public function update(
        User $actor,
        Course $course,
        int $lessonId,
        array $data,
        ?UploadedFile $videoFile,
        ?UploadedFile $documentFile,
        bool $archiveVideo,
        bool $archiveDocument,
        int $expectedContentVersion,
    ): Lesson {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        $uploadedAssets = [];

        try {
            $videoMeta = null;
            if ($videoFile !== null) {
                $videoMeta = $this->storage->store($videoFile, (int) $course->id, 'video');
                $uploadedAssets[] = $videoMeta;
            }

            $documentMeta = null;
            if ($documentFile !== null) {
                $documentMeta = $this->storage->store($documentFile, (int) $course->id, 'document');
                $uploadedAssets[] = $documentMeta;
            }

            return DB::transaction(function () use (
                $actor,
                $course,
                $lessonId,
                $data,
                $videoMeta,
                $documentMeta,
                $archiveVideo,
                $archiveDocument,
                $expectedContentVersion,
            ): Lesson {
                $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

                $lesson = Lesson::query()
                    ->where('course_id', $lockedCourse->id)
                    ->whereKey($lessonId)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->first();

                abort_if($lesson === null, 404, 'Không tìm thấy bài học trong khóa học này.');

                $targetSectionId = (int) $data['section_id'];
                $targetSection = Section::query()
                    ->where('course_id', $lockedCourse->id)
                    ->whereKey($targetSectionId)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->first();

                abort_if($targetSection === null, 404, 'Không tìm thấy chương đích trong khóa học này.');

                $changed = false;

                if ((int) $lesson->section_id !== (int) $targetSection->id) {
                    $maxDestOrder = (int) (Lesson::query()
                        ->where('section_id', $targetSection->id)
                        ->lockForUpdate()
                        ->max('order_index') ?? 0);

                    $lesson->section()->associate($targetSection);
                    $lesson->order_index = $maxDestOrder + 1;
                    $changed = true;
                }

                $lesson->title = trim($data['title']);
                $lesson->content = isset($data['content']) && trim((string) $data['content']) !== ''
                    ? trim((string) $data['content'])
                    : null;
                $lesson->duration = max(0, (int) $data['duration']);

                $now = now();
                $maxAssetOrder = (int) (LessonAsset::query()
                    ->where('lesson_id', $lesson->id)
                    ->lockForUpdate()
                    ->max('order_index') ?? 0);

                if ($videoMeta !== null || $archiveVideo) {
                    $archivedCount = LessonAsset::query()
                        ->where('lesson_id', $lesson->id)
                        ->where('kind', 'video')
                        ->whereNull('archived_at')
                        ->update([
                            'archived_at' => $now,
                            'updated_at' => $now,
                        ]);

                    if ($archivedCount > 0) {
                        $changed = true;
                    }
                }

                if ($videoMeta !== null) {
                    $maxAssetOrder++;
                    $this->persistAsset($lesson, 'video', $videoMeta, $maxAssetOrder);
                    $changed = true;
                }

                if ($documentMeta !== null || $archiveDocument) {
                    $archivedCount = LessonAsset::query()
                        ->where('lesson_id', $lesson->id)
                        ->where('kind', 'document')
                        ->whereNull('archived_at')
                        ->update([
                            'archived_at' => $now,
                            'updated_at' => $now,
                        ]);

                    if ($archivedCount > 0) {
                        $changed = true;
                    }
                }

                if ($documentMeta !== null) {
                    $maxAssetOrder++;
                    $this->persistAsset($lesson, 'document', $documentMeta, $maxAssetOrder);
                    $changed = true;
                }

                $hasActiveVideo = LessonAsset::query()
                    ->where('lesson_id', $lesson->id)
                    ->where('kind', 'video')
                    ->whereNull('archived_at')
                    ->exists();

                $lesson->media_type = $hasActiveVideo ? 'video' : 'text';

                if ($lesson->isDirty()) {
                    $lesson->saveOrFail();
                    $changed = true;
                }

                if ($changed) {
                    $this->bumpContentVersion($lockedCourse);
                }

                return $lesson;
            }, 1);
        } catch (Throwable $exception) {
            foreach ($uploadedAssets as $meta) {
                $this->discardUnreferencedUpload($meta['storage_disk'], $meta['object_key']);
            }

            throw $exception;
        }
    }

    public function archive(User $actor, Course $course, int $lessonId, int $expectedContentVersion): Lesson
    {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        return DB::transaction(function () use ($actor, $course, $lessonId, $expectedContentVersion): Lesson {
            $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

            $lesson = Lesson::query()
                ->where('course_id', $lockedCourse->id)
                ->whereKey($lessonId)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->first();

            abort_if($lesson === null, 404, 'Không tìm thấy bài học trong khóa học này.');

            $now = now();

            LessonAsset::query()
                ->where('lesson_id', $lesson->id)
                ->whereNull('archived_at')
                ->update([
                    'archived_at' => $now,
                    'updated_at' => $now,
                ]);

            $lesson->archived_at = $now;
            $lesson->saveOrFail();

            $this->bumpContentVersion($lockedCourse);

            return $lesson;
        }, 1);
    }

    /**
     * @param  array<int, int|string>  $orderedLessonIds
     */
    public function reorderInSection(
        User $actor,
        Course $course,
        int $sectionId,
        array $orderedLessonIds,
        int $expectedContentVersion,
    ): void {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        DB::transaction(function () use ($actor, $course, $sectionId, $orderedLessonIds, $expectedContentVersion): void {
            $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

            $section = Section::query()
                ->where('course_id', $lockedCourse->id)
                ->whereKey($sectionId)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->first();

            abort_if($section === null, 404, 'Không tìm thấy chương trong khóa học này.');

            $allLessons = Lesson::query()
                ->where('course_id', $lockedCourse->id)
                ->where('section_id', $section->id)
                ->orderBy('order_index')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'order_index', 'archived_at']);

            $activeLessons = $allLessons->filter(fn (Lesson $lesson): bool => $lesson->archived_at === null)->values();
            $currentActiveIds = $activeLessons->pluck('id')->map(fn ($id): int => (int) $id)->all();

            $normalizedIds = array_values(array_map(fn ($id): int => (int) $id, $orderedLessonIds));
            $uniqueIds = array_values(array_unique($normalizedIds));

            if (count($normalizedIds) !== count($currentActiveIds)
                || count($uniqueIds) !== count($currentActiveIds)) {
                throw ValidationException::withMessages([
                    'lessonOrder' => 'Danh sách thứ tự bài học không khớp với các bài học hiện có trong chương.',
                ]);
            }

            $activeIdSet = array_flip($currentActiveIds);
            foreach ($normalizedIds as $lessonId) {
                if (! isset($activeIdSet[$lessonId])) {
                    throw ValidationException::withMessages([
                        'lessonOrder' => 'Có bài học không thuộc chương này hoặc đã bị lưu trữ.',
                    ]);
                }
            }

            if ($normalizedIds === $currentActiveIds) {
                return;
            }

            $maxOrder = (int) ($allLessons->max('order_index') ?? 0);
            $archivedOrderSet = $allLessons
                ->filter(fn (Lesson $lesson): bool => $lesson->archived_at !== null)
                ->pluck('order_index')
                ->map(fn ($order): int => (int) $order)
                ->flip()
                ->all();

            // Phase 1: move active lessons above max order_index to prevent uq_lessons_1 collisions.
            $tempOrder = $maxOrder + 1;
            foreach ($normalizedIds as $lessonId) {
                Lesson::query()
                    ->where('course_id', $lockedCourse->id)
                    ->where('section_id', $section->id)
                    ->whereKey($lessonId)
                    ->update(['order_index' => $tempOrder]);
                $tempOrder++;
            }

            // Phase 2: assign compact strictly ascending order_index values skipping archived lessons.
            $now = now();
            $candidate = 1;
            foreach ($normalizedIds as $lessonId) {
                while (isset($archivedOrderSet[$candidate])) {
                    $candidate++;
                }

                Lesson::query()
                    ->where('course_id', $lockedCourse->id)
                    ->where('section_id', $section->id)
                    ->whereKey($lessonId)
                    ->update([
                        'order_index' => $candidate,
                        'updated_at' => $now,
                    ]);
                $candidate++;
            }

            $this->bumpContentVersion($lockedCourse);
        }, 1);
    }

    /**
     * @param  array{
     *     storage_disk: string,
     *     object_key: string,
     *     original_name: string,
     *     mime_type: string,
     *     size_bytes: int,
     *     sha256: string
     * }  $meta
     */
    private function persistAsset(Lesson $lesson, string $kind, array $meta, int $orderIndex): LessonAsset
    {
        $asset = new LessonAsset;
        $asset->forceFill([
            'lesson_id' => $lesson->id,
            'kind' => $kind,
            'storage_disk' => $meta['storage_disk'],
            'object_key' => $meta['object_key'],
            'original_name' => $meta['original_name'],
            'mime_type' => $meta['mime_type'],
            'size_bytes' => $meta['size_bytes'],
            'sha256' => $meta['sha256'],
            'order_index' => $orderIndex,
        ])->saveOrFail();

        return $asset;
    }

    private function discardUnreferencedUpload(string $diskName, string $objectKey): void
    {
        try {
            if (! LessonAssetStorage::isManagedPath($objectKey)
                || LessonAsset::query()->where('object_key', $objectKey)->exists()) {
                return;
            }

            $this->storage->deleteNewUpload($diskName, $objectKey);
        } catch (Throwable $cleanupException) {
            report($cleanupException);
        }
    }

    private function lockAndAuthorizeCourse(User $actor, Course $course, int $expectedContentVersion): Course
    {
        $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->id);
        $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);

        Gate::forUser($lockedActor)->authorize('updateAsInstructor', $lockedCourse);

        if ((int) $lockedCourse->content_version !== $expectedContentVersion) {
            abort(409, 'Nội dung khóa học đã thay đổi ở phiên khác. Hãy tải lại trang trước khi lưu.');
        }

        return $lockedCourse;
    }

    private function bumpContentVersion(Course $lockedCourse): void
    {
        abort_if($lockedCourse->content_version >= 4294967295, 409, 'Phiên bản đã đạt giới hạn lưu trữ.');
        $lockedCourse->content_version++;
        $lockedCourse->saveOrFail();
    }
}
