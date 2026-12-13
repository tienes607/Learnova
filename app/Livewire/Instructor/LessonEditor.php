<?php

namespace App\Livewire\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseLessonService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpKernel\Exception\HttpException;

class LessonEditor extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $courseId;

    #[Locked]
    public ?int $lessonId = null;

    public int $contentVersion;

    public int $sectionId;

    public string $title = '';

    public string $duration = '0';

    public string $content = '';

    /** @var TemporaryUploadedFile|UploadedFile|null */
    public $videoUpload = null;

    /** @var TemporaryUploadedFile|UploadedFile|null */
    public $documentUpload = null;

    public bool $removeExistingVideo = false;

    public bool $removeExistingDocument = false;

    public bool $showArchiveModal = false;

    public ?string $statusMessage = null;

    public ?string $conflictMessage = null;

    private ?User $authorizedActor = null;

    private ?Course $authorizedCourse = null;

    public function mount(Course $course, Section $section, ?Lesson $lesson = null): void
    {
        $this->courseId = (int) $course->id;
        [, $authorizedCourse] = $this->authorizeInstructorCourse();

        abort_if((int) $section->course_id !== (int) $authorizedCourse->id || $section->archived_at !== null, 404);

        $this->contentVersion = (int) $authorizedCourse->content_version;
        $this->sectionId = (int) $section->id;

        if ($lesson !== null && $lesson->exists) {
            abort_if((int) $lesson->course_id !== (int) $authorizedCourse->id || $lesson->archived_at !== null, 404);

            $this->lessonId = (int) $lesson->id;
            $this->sectionId = (int) $lesson->section_id;
            $this->title = $lesson->title;
            $this->duration = (string) $lesson->duration;
            $this->content = (string) ($lesson->content ?? '');
        }
    }

    public function updatedVideoUpload(): void
    {
        $this->authorizeInstructorCourse();
        $this->resetErrorBag('videoUpload');
        $this->removeExistingVideo = false;

        $this->validateOnly('videoUpload', $this->uploadRules(), $this->validationMessages());
    }

    public function updatedDocumentUpload(): void
    {
        $this->authorizeInstructorCourse();
        $this->resetErrorBag('documentUpload');
        $this->removeExistingDocument = false;

        $this->validateOnly('documentUpload', $this->uploadRules(), $this->validationMessages());
    }

    public function clearVideoUpload(): void
    {
        $this->authorizeInstructorCourse();
        $this->videoUpload = null;
        $this->resetErrorBag('videoUpload');
    }

    public function clearDocumentUpload(): void
    {
        $this->authorizeInstructorCourse();
        $this->documentUpload = null;
        $this->resetErrorBag('documentUpload');
    }

    public function markRemoveExistingVideo(): void
    {
        $this->authorizeInstructorCourse();
        $this->videoUpload = null;
        $this->removeExistingVideo = true;
    }

    public function markRemoveExistingDocument(): void
    {
        $this->authorizeInstructorCourse();
        $this->documentUpload = null;
        $this->removeExistingDocument = true;
    }

    public function save(CourseLessonService $service): mixed
    {
        [$actor, $course] = $this->authorizeInstructorCourse();

        $this->title = trim($this->title);
        $this->duration = trim($this->duration);

        $validated = $this->validate(
            array_merge([
                'title' => ['required', 'string', 'max:255'],
                'duration' => ['required', 'integer', 'min:0', 'max:1440'],
                'sectionId' => [
                    'required',
                    'integer',
                    Rule::exists('sections', 'id')
                        ->where('course_id', $course->id)
                        ->whereNull('archived_at'),
                ],
                'content' => ['nullable', 'string'],
            ], $this->uploadRules()),
            $this->validationMessages(),
        );

        $videoFile = $this->videoUpload instanceof UploadedFile ? $this->videoUpload : null;
        $documentFile = $this->documentUpload instanceof UploadedFile ? $this->documentUpload : null;

        try {
            if ($this->lessonId === null) {
                $lesson = $service->create(
                    $actor,
                    $course,
                    (int) $validated['sectionId'],
                    [
                        'title' => $validated['title'],
                        'duration' => (int) $validated['duration'],
                        'content' => $validated['content'] ?? null,
                    ],
                    $videoFile,
                    $documentFile,
                    $this->contentVersion,
                );

                return redirect()
                    ->route('instructor.courses.lessons.edit', [$course, $lesson])
                    ->with('status', 'Đã tạo bài học mới thành công.');
            }

            $lesson = $service->update(
                $actor,
                $course,
                $this->lessonId,
                [
                    'title' => $validated['title'],
                    'duration' => (int) $validated['duration'],
                    'content' => $validated['content'] ?? null,
                    'section_id' => (int) $validated['sectionId'],
                ],
                $videoFile,
                $documentFile,
                $this->removeExistingVideo,
                $this->removeExistingDocument,
                $this->contentVersion,
            );

            $course->refresh();
            $this->contentVersion = (int) $course->content_version;
            $this->sectionId = (int) $lesson->section_id;
            $this->videoUpload = null;
            $this->documentUpload = null;
            $this->removeExistingVideo = false;
            $this->removeExistingDocument = false;
            $this->conflictMessage = null;
            $this->statusMessage = 'Đã lưu bài học thành công.';

            return null;
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                $this->conflictMessage = $exception->getMessage();

                return null;
            }

            throw $exception;
        }
    }

    public function openArchiveModal(): void
    {
        $this->authorizeInstructorCourse();

        if ($this->lessonId === null) {
            return;
        }

        $this->showArchiveModal = true;
    }

    public function closeArchiveModal(): void
    {
        $this->showArchiveModal = false;
    }

    public function confirmArchiveLesson(CourseLessonService $service): mixed
    {
        [$actor, $course] = $this->authorizeInstructorCourse();

        if ($this->lessonId === null) {
            return null;
        }

        try {
            $service->archive($actor, $course, $this->lessonId, $this->contentVersion);

            return redirect()
                ->route('instructor.courses.curriculum', $course)
                ->with('status', 'Đã xóa bài học khỏi chương.');
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                $this->conflictMessage = $exception->getMessage();
                $this->showArchiveModal = false;

                return null;
            }

            throw $exception;
        }
    }

    public function render(): View
    {
        [, $course] = $this->authorizeInstructorCourse();

        $sections = Section::query()
            ->where('course_id', $course->id)
            ->whereNull('archived_at')
            ->orderBy('order_index')
            ->orderBy('id')
            ->get(['id', 'title', 'order_index']);

        $lesson = null;
        $activeVideoAsset = null;
        $activeDocumentAsset = null;

        if ($this->lessonId !== null) {
            $lesson = Lesson::query()
                ->where('course_id', $course->id)
                ->whereKey($this->lessonId)
                ->whereNull('archived_at')
                ->with([
                    'assets' => function ($query): void {
                        $query->whereNull('archived_at')
                            ->orderByDesc('order_index')
                            ->orderByDesc('id');
                    },
                ])
                ->first();

            abort_if($lesson === null, 404);

            $activeVideoAsset = $lesson->assets->firstWhere('kind', 'video');
            $activeDocumentAsset = $lesson->assets->firstWhere('kind', 'document');
        }

        return view('livewire.instructor.lesson-editor', [
            'course' => $course,
            'lesson' => $lesson,
            'sections' => $sections,
            'activeVideoAsset' => $activeVideoAsset instanceof LessonAsset ? $activeVideoAsset : null,
            'activeDocumentAsset' => $activeDocumentAsset instanceof LessonAsset ? $activeDocumentAsset : null,
            'videoMaxMb' => (int) max(1, round((int) config('course-basic.lesson_video_max_kb', 512000) / 1024)),
            'documentMaxMb' => (int) max(1, round((int) config('course-basic.lesson_document_max_kb', 20480) / 1024)),
        ]);
    }

    /** @return array<string, mixed> */
    private function uploadRules(): array
    {
        return [
            'videoUpload' => [
                'nullable',
                'file',
                'mimetypes:video/mp4,application/mp4,video/webm',
                'max:'.(int) config('course-basic.lesson_video_max_kb', 512000),
            ],
            'documentUpload' => [
                'nullable',
                'file',
                'mimetypes:application/pdf',
                'max:'.(int) config('course-basic.lesson_document_max_kb', 20480),
            ],
        ];
    }

    /** @return array<string, string> */
    private function validationMessages(): array
    {
        $videoMaxMb = (int) max(1, round((int) config('course-basic.lesson_video_max_kb', 512000) / 1024));
        $documentMaxMb = (int) max(1, round((int) config('course-basic.lesson_document_max_kb', 20480) / 1024));

        return [
            'title.required' => 'Vui lòng nhập tiêu đề bài học.',
            'title.max' => 'Tiêu đề bài học tối đa 255 ký tự.',
            'duration.required' => 'Vui lòng nhập thời lượng bài học (phút).',
            'duration.integer' => 'Thời lượng phải là số nguyên không âm.',
            'duration.min' => 'Thời lượng không được nhỏ hơn 0 phút.',
            'duration.max' => 'Thời lượng tối đa 1440 phút.',
            'sectionId.required' => 'Vui lòng chọn chương cho bài học.',
            'sectionId.exists' => 'Chương đã chọn không thuộc khóa học này.',
            'videoUpload.mimetypes' => 'Video chỉ hỗ trợ định dạng MP4 hoặc WebM.',
            'videoUpload.max' => "Video vượt quá dung lượng tối đa {$videoMaxMb} MB.",
            'documentUpload.mimetypes' => 'Tài liệu đính kèm chỉ hỗ trợ định dạng PDF.',
            'documentUpload.max' => "Tài liệu PDF vượt quá dung lượng tối đa {$documentMaxMb} MB.",
        ];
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

        $course = Course::query()->findOrFail($this->courseId);
        Gate::forUser($actor)->authorize('updateAsInstructor', $course);

        $this->authorizedActor = $actor;
        $this->authorizedCourse = $course;

        return [$actor, $course];
    }
}
