<?php

namespace App\Livewire\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseGovernance;
use App\Services\CourseLessonService;
use App\Services\CourseSectionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;

class Curriculum extends Component
{
    #[Locked]
    public int $courseId;

    #[Locked]
    public int $contentVersion;

    /** @var list<int> */
    public array $sectionOrder = [];

    /** @var array<int, list<int>> */
    public array $lessonOrders = [];

    /** @var list<int> */
    public array $dirtyLessonSectionIds = [];

    public bool $orderDirty = false;

    public ?string $statusMessage = null;

    public ?string $conflictMessage = null;

    public bool $showSectionModal = false;

    public ?int $editingSectionId = null;

    public string $sectionTitle = '';

    public bool $showArchiveModal = false;

    public ?int $archivingSectionId = null;

    public string $archivingSectionTitle = '';

    public int $archivingLessonCount = 0;

    private ?User $authorizedActor = null;

    private ?Course $authorizedCourse = null;

    public function mount(Course $course): void
    {
        $this->courseId = (int) $course->id;
        [, $authorizedCourse] = $this->authorizeInstructorCourse();

        $this->contentVersion = (int) $authorizedCourse->content_version;
        $this->syncOrderFromDatabase($authorizedCourse);
    }

    public function openCreateSectionModal(): void
    {
        $this->authorizeInstructorCourse();
        $this->resetValidation();
        $this->conflictMessage = null;
        $this->editingSectionId = null;
        $this->sectionTitle = '';
        $this->showSectionModal = true;
    }

    public function openEditSectionModal(int $sectionId): void
    {
        [, $course] = $this->authorizeInstructorCourse();

        $section = Section::query()
            ->where('course_id', $course->id)
            ->whereKey($sectionId)
            ->whereNull('archived_at')
            ->first();

        abort_if($section === null, 404);

        $this->resetValidation();
        $this->conflictMessage = null;
        $this->editingSectionId = (int) $section->id;
        $this->sectionTitle = $section->title;
        $this->showSectionModal = true;
    }

    public function closeSectionModal(): void
    {
        $this->showSectionModal = false;
        $this->editingSectionId = null;
        $this->sectionTitle = '';
        $this->resetValidation();
    }

    public function saveSection(CourseSectionService $service): void
    {
        [$actor, $course] = $this->authorizeInstructorCourse();

        $this->sectionTitle = trim($this->sectionTitle);
        $validated = $this->validate(
            [
                'sectionTitle' => ['required', 'string', 'max:255'],
            ],
            [
                'sectionTitle.required' => 'Vui lòng nhập tên chương.',
                'sectionTitle.max' => 'Tên chương tối đa 255 ký tự.',
            ],
        );

        try {
            if ($this->editingSectionId === null) {
                $created = $service->create($actor, $course, $validated['sectionTitle'], $this->contentVersion);
                $this->sectionOrder[] = (int) $created->id;
                $this->lessonOrders[(int) $created->id] = [];
                $this->statusMessage = 'Đã thêm chương mới vào khóa học.';
            } else {
                $service->rename($actor, $course, $this->editingSectionId, $validated['sectionTitle'], $this->contentVersion);
                $this->statusMessage = 'Đã cập nhật tên chương.';
            }

            $course->refresh();
            $this->contentVersion = (int) $course->content_version;
            $this->conflictMessage = null;
            $this->closeSectionModal();
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                $this->conflictMessage = $exception->getMessage();
                $this->closeSectionModal();

                return;
            }

            throw $exception;
        }
    }

    public function openArchiveModal(int $sectionId): void
    {
        [, $course] = $this->authorizeInstructorCourse();

        $section = Section::query()
            ->where('course_id', $course->id)
            ->whereKey($sectionId)
            ->whereNull('archived_at')
            ->withCount([
                'lessons as active_lessons_count' => function ($query): void {
                    $query->whereNull('archived_at');
                },
            ])
            ->first();

        abort_if($section === null, 404);

        $this->conflictMessage = null;
        $this->archivingSectionId = (int) $section->id;
        $this->archivingSectionTitle = $section->title;
        $this->archivingLessonCount = (int) $section->active_lessons_count;
        $this->showArchiveModal = true;
    }

    public function closeArchiveModal(): void
    {
        $this->showArchiveModal = false;
        $this->archivingSectionId = null;
        $this->archivingSectionTitle = '';
        $this->archivingLessonCount = 0;
    }

    public function confirmArchiveSection(CourseSectionService $service): void
    {
        [$actor, $course] = $this->authorizeInstructorCourse();

        if ($this->archivingSectionId === null) {
            return;
        }

        try {
            $archivedId = $this->archivingSectionId;
            $service->archive($actor, $course, $archivedId, $this->contentVersion);

            $this->sectionOrder = array_values(array_filter(
                $this->sectionOrder,
                fn (int $id): bool => $id !== $archivedId,
            ));
            unset($this->lessonOrders[$archivedId]);
            $this->dirtyLessonSectionIds = array_values(array_filter(
                $this->dirtyLessonSectionIds,
                fn (int $id): bool => $id !== $archivedId,
            ));

            $course->refresh();
            $this->contentVersion = (int) $course->content_version;
            $this->conflictMessage = null;
            $this->statusMessage = 'Đã xóa chương khỏi bản nháp khóa học.';
            $this->closeArchiveModal();
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                $this->conflictMessage = $exception->getMessage();
                $this->closeArchiveModal();

                return;
            }

            throw $exception;
        }
    }

    public function moveSection(int $sectionId, string $direction): void
    {
        $this->authorizeInstructorCourse();

        if (! in_array($direction, ['up', 'down'], true)) {
            return;
        }

        $index = array_search($sectionId, $this->sectionOrder, true);
        if ($index === false) {
            return;
        }

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($this->sectionOrder[$targetIndex])) {
            return;
        }

        [$this->sectionOrder[$index], $this->sectionOrder[$targetIndex]] = [
            $this->sectionOrder[$targetIndex],
            $this->sectionOrder[$index],
        ];

        $this->orderDirty = true;
        $this->statusMessage = null;
        $this->conflictMessage = null;
    }

    public function moveLesson(int $sectionId, int $lessonId, string $direction): void
    {
        $this->authorizeInstructorCourse();

        if (! in_array($direction, ['up', 'down'], true) || ! isset($this->lessonOrders[$sectionId])) {
            return;
        }

        $order = $this->lessonOrders[$sectionId];
        $index = array_search($lessonId, $order, true);
        if ($index === false) {
            return;
        }

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($order[$targetIndex])) {
            return;
        }

        [$order[$index], $order[$targetIndex]] = [$order[$targetIndex], $order[$index]];
        $this->lessonOrders[$sectionId] = $order;

        if (! in_array($sectionId, $this->dirtyLessonSectionIds, true)) {
            $this->dirtyLessonSectionIds[] = $sectionId;
        }

        $this->orderDirty = true;
        $this->statusMessage = null;
        $this->conflictMessage = null;
    }

    /**
     * @param  array<int, int|string>  $orderedIds
     */
    public function applyDragOrder(array $orderedIds): void
    {
        $this->authorizeInstructorCourse();

        $normalized = array_values(array_map(fn ($id): int => (int) $id, $orderedIds));
        $currentSorted = $this->sectionOrder;
        $incomingSorted = $normalized;
        sort($currentSorted);
        sort($incomingSorted);

        if ($currentSorted !== $incomingSorted) {
            return;
        }

        if ($normalized !== $this->sectionOrder) {
            $this->sectionOrder = $normalized;
            $this->orderDirty = true;
            $this->statusMessage = null;
            $this->conflictMessage = null;
        }
    }

    public function saveOrder(CourseSectionService $sectionService, CourseLessonService $lessonService): void
    {
        [$actor, $course] = $this->authorizeInstructorCourse();

        try {
            $sectionService->reorder($actor, $course, $this->sectionOrder, $this->contentVersion);
            $course->refresh();
            $this->contentVersion = (int) $course->content_version;

            foreach ($this->dirtyLessonSectionIds as $sectionId) {
                if (! isset($this->lessonOrders[$sectionId])) {
                    continue;
                }

                $lessonService->reorderInSection(
                    $actor,
                    $course,
                    $sectionId,
                    $this->lessonOrders[$sectionId],
                    $this->contentVersion,
                );
                $course->refresh();
                $this->contentVersion = (int) $course->content_version;
            }

            $this->syncOrderFromDatabase($course);
            $this->dirtyLessonSectionIds = [];
            $this->orderDirty = false;
            $this->conflictMessage = null;
            $this->statusMessage = 'Thứ tự mới đã được lưu. Bài học và tài liệu đính kèm được giữ nguyên.';
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                $this->conflictMessage = $exception->getMessage();

                return;
            }

            throw $exception;
        }
    }

    public function submitForReview(CourseGovernance $governance): void
    {
        [$actor, $course] = $this->authorizeInstructorCourse();
        $this->resetValidation('submission');
        $this->statusMessage = null;

        if ($this->orderDirty) {
            $this->addError('submission', 'Hãy lưu thứ tự chương và bài học trước khi gửi duyệt.');

            return;
        }

        try {
            $governance->submit($actor, $course, $this->contentVersion);
        } catch (InvalidArgumentException $exception) {
            $this->addError('submission', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Đã gửi khóa học để quản trị viên kiểm duyệt.');
        $this->redirectRoute('instructor.courses.index');
    }

    public function render(CourseSectionService $service): View
    {
        [, $course] = $this->authorizeInstructorCourse();
        $sections = $this->orderedActiveSections($course, $service);

        return view('livewire.instructor.curriculum', [
            'course' => $course,
            'sections' => $sections,
        ]);
    }

    /**
     * @return Collection<int, Section>
     */
    private function orderedActiveSections(Course $course, CourseSectionService $service): Collection
    {
        $activeSections = $service->listActiveSections($course);
        $byId = $activeSections->keyBy('id');

        $ordered = new Collection;
        foreach ($this->sectionOrder as $sectionId) {
            if ($byId->has($sectionId)) {
                $ordered->push($byId->get($sectionId));
                $byId->forget($sectionId);
            }
        }

        foreach ($byId as $remainingSection) {
            $ordered->push($remainingSection);
        }

        foreach ($ordered as $section) {
            $desiredLessonOrder = $this->lessonOrders[(int) $section->id] ?? null;
            if ($desiredLessonOrder === null) {
                continue;
            }

            $lessonsById = $section->lessons->keyBy('id');
            $orderedLessons = new Collection;
            foreach ($desiredLessonOrder as $lessonId) {
                if ($lessonsById->has($lessonId)) {
                    $orderedLessons->push($lessonsById->get($lessonId));
                    $lessonsById->forget($lessonId);
                }
            }
            foreach ($lessonsById as $remainingLesson) {
                $orderedLessons->push($remainingLesson);
            }
            $section->setRelation('lessons', $orderedLessons);
        }

        return $ordered;
    }

    private function syncOrderFromDatabase(Course $course): void
    {
        $sectionIds = Section::query()
            ->where('course_id', $course->id)
            ->whereNull('archived_at')
            ->orderBy('order_index')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $this->sectionOrder = $sectionIds;

        $lessons = Lesson::query()
            ->where('course_id', $course->id)
            ->whereIn('section_id', $sectionIds)
            ->whereNull('archived_at')
            ->orderBy('order_index')
            ->orderBy('id')
            ->get(['id', 'section_id']);

        $grouped = [];
        foreach ($sectionIds as $sectionId) {
            $grouped[$sectionId] = [];
        }
        foreach ($lessons as $lesson) {
            $grouped[(int) $lesson->section_id][] = (int) $lesson->id;
        }

        $this->lessonOrders = $grouped;
    }

    /**
     * @return array{User, Course}
     */
    private function authorizeInstructorCourse(): array
    {
        if ($this->authorizedActor !== null && $this->authorizedCourse !== null) {
            return [$this->authorizedActor, $this->authorizedCourse];
        }

        abort_unless(config('course-basic.enabled') === true, 503, 'Course Basic chưa được bật.');

        $actor = auth('web')->user();
        abort_if($actor === null, 401, 'Bạn cần đăng nhập.');

        $course = Course::query()->with('latestSubmission')->findOrFail($this->courseId);
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        $this->authorizedActor = $actor;
        $this->authorizedCourse = $course;

        return [$actor, $course];
    }
}
