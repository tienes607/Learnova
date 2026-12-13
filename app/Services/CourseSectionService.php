<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CourseSectionService
{
    /**
     * @return Collection<int, Section>
     */
    public function listActiveSections(Course $course): Collection
    {
        return Section::query()
            ->where('course_id', $course->id)
            ->whereNull('archived_at')
            ->with([
                'lessons' => function ($lessonQuery): void {
                    $lessonQuery
                        ->whereNull('archived_at')
                        ->orderBy('order_index')
                        ->orderBy('id')
                        ->withCount([
                            'assets as active_documents_count' => function (Builder $assetQuery): void {
                                $assetQuery
                                    ->whereNull('archived_at')
                                    ->where('kind', 'document');
                            },
                        ]);
                },
            ])
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();
    }

    public function create(User $actor, Course $course, string $title, int $expectedContentVersion): Section
    {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        return DB::transaction(function () use ($actor, $course, $title, $expectedContentVersion): Section {
            $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

            $maxOrder = (int) (Section::query()
                ->where('course_id', $lockedCourse->id)
                ->lockForUpdate()
                ->max('order_index') ?? 0);

            $section = new Section;
            $section->course()->associate($lockedCourse);
            $section->title = trim($title);
            $section->order_index = $maxOrder + 1;
            $section->saveOrFail();

            $this->bumpContentVersion($lockedCourse);

            return $section;
        }, 1);
    }

    public function rename(User $actor, Course $course, int $sectionId, string $title, int $expectedContentVersion): Section
    {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        return DB::transaction(function () use ($actor, $course, $sectionId, $title, $expectedContentVersion): Section {
            $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

            $section = Section::query()
                ->where('course_id', $lockedCourse->id)
                ->whereKey($sectionId)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->first();

            abort_if($section === null, 404, 'Không tìm thấy chương trong khóa học này.');

            $section->title = trim($title);

            if ($section->isDirty('title')) {
                $section->saveOrFail();
                $this->bumpContentVersion($lockedCourse);
            }

            return $section;
        }, 1);
    }

    public function archive(User $actor, Course $course, int $sectionId, int $expectedContentVersion): Section
    {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        return DB::transaction(function () use ($actor, $course, $sectionId, $expectedContentVersion): Section {
            $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

            $section = Section::query()
                ->where('course_id', $lockedCourse->id)
                ->whereKey($sectionId)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->first();

            abort_if($section === null, 404, 'Không tìm thấy chương trong khóa học này.');

            $now = now();

            Lesson::query()
                ->where('course_id', $lockedCourse->id)
                ->where('section_id', $section->id)
                ->whereNull('archived_at')
                ->update([
                    'archived_at' => $now,
                    'updated_at' => $now,
                ]);

            $section->archived_at = $now;
            $section->saveOrFail();

            $this->bumpContentVersion($lockedCourse);

            return $section;
        }, 1);
    }

    /**
     * @param  array<int, int|string>  $orderedSectionIds
     */
    public function reorder(User $actor, Course $course, array $orderedSectionIds, int $expectedContentVersion): void
    {
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        DB::transaction(function () use ($actor, $course, $orderedSectionIds, $expectedContentVersion): void {
            $lockedCourse = $this->lockAndAuthorizeCourse($actor, $course, $expectedContentVersion);

            $allSections = Section::query()
                ->where('course_id', $lockedCourse->id)
                ->orderBy('order_index')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'order_index', 'archived_at']);

            $activeSections = $allSections->filter(fn (Section $section): bool => $section->archived_at === null)->values();
            $currentActiveIds = $activeSections->pluck('id')->map(fn ($id): int => (int) $id)->all();

            $normalizedIds = array_values(array_map(fn ($id): int => (int) $id, $orderedSectionIds));
            $uniqueIds = array_values(array_unique($normalizedIds));

            if (count($normalizedIds) !== count($currentActiveIds)
                || count($uniqueIds) !== count($currentActiveIds)) {
                throw ValidationException::withMessages([
                    'sectionOrder' => 'Danh sách thứ tự chương không khớp với các chương hiện có của khóa học.',
                ]);
            }

            $activeIdSet = array_flip($currentActiveIds);
            foreach ($normalizedIds as $sectionId) {
                if (! isset($activeIdSet[$sectionId])) {
                    throw ValidationException::withMessages([
                        'sectionOrder' => 'Có chương không thuộc khóa học này hoặc đã bị lưu trữ.',
                    ]);
                }
            }

            if ($normalizedIds === $currentActiveIds) {
                return;
            }

            $maxOrder = (int) ($allSections->max('order_index') ?? 0);
            $archivedOrderSet = $allSections
                ->filter(fn (Section $section): bool => $section->archived_at !== null)
                ->pluck('order_index')
                ->map(fn ($order): int => (int) $order)
                ->flip()
                ->all();

            // Phase 1: move active sections above current max order_index to prevent uq_sections_1 collisions.
            $tempOrder = $maxOrder + 1;
            foreach ($normalizedIds as $sectionId) {
                Section::query()
                    ->where('course_id', $lockedCourse->id)
                    ->whereKey($sectionId)
                    ->update(['order_index' => $tempOrder]);
                $tempOrder++;
            }

            // Phase 2: assign compact strictly ascending order_index slots skipping archived sections.
            $now = now();
            $candidate = 1;
            foreach ($normalizedIds as $sectionId) {
                while (isset($archivedOrderSet[$candidate])) {
                    $candidate++;
                }

                Section::query()
                    ->where('course_id', $lockedCourse->id)
                    ->whereKey($sectionId)
                    ->update([
                        'order_index' => $candidate,
                        'updated_at' => $now,
                    ]);
                $candidate++;
            }

            $this->bumpContentVersion($lockedCourse);
        }, 1);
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
