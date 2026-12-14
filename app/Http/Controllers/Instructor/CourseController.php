<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListInstructorCoursesRequest;
use App\Http\Requests\SaveCourseDraftRequest;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Services\CourseBasicService;
use App\Services\CourseThumbnailStorage;
use App\Services\InstructorCourseListService;
use App\Services\LessonAssetStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseController extends Controller
{
    public function __construct(
        private CourseBasicService $service,
        private CourseThumbnailStorage $thumbnails,
        private InstructorCourseListService $listService,
        private LessonAssetStorage $lessonAssets,
    ) {}

    public function index(ListInstructorCoursesRequest $request): View
    {
        Gate::authorize('viewAnyAsInstructor', Course::class);

        $filters = $request->filters();
        $instructor = $request->user('web');

        return view('instructor.courses.index', [
            'courses' => $this->listService->paginate($instructor, $filters),
            'summary' => $this->listService->summary($instructor),
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('createAsInstructor', Course::class);

        return $this->form(new Course);
    }

    public function store(SaveCourseDraftRequest $request): RedirectResponse
    {
        $course = $this->service->save(
            $request->user(),
            $request->safe()->except(['thumbnail']),
            $request->file('thumbnail'),
        );

        return redirect()->route('instructor.courses.edit', $course)
            ->with('status', 'Đã lưu bản nháp.');
    }

    public function edit(Course $course): View
    {
        $course->load('latestSubmission');
        Gate::authorize('updateAsInstructor', $course);

        return $this->form($course);
    }

    public function curriculum(Course $course): View
    {
        Gate::authorize('updateAsInstructor', $course);

        return view('instructor.courses.curriculum', [
            'course' => $course,
        ]);
    }

    public function createLesson(Course $course, Section $section): View
    {
        Gate::authorize('updateAsInstructor', $course);
        abort_if((int) $section->course_id !== (int) $course->id || $section->archived_at !== null, 404);

        return view('instructor.courses.lesson-form', [
            'course' => $course,
            'section' => $section,
            'lesson' => null,
        ]);
    }

    public function editLesson(Course $course, Lesson $lesson): View
    {
        Gate::authorize('updateAsInstructor', $course);
        abort_if((int) $lesson->course_id !== (int) $course->id || $lesson->archived_at !== null, 404);

        $section = $lesson->section()->whereNull('archived_at')->first();
        abort_if($section === null, 404);

        return view('instructor.courses.lesson-form', [
            'course' => $course,
            'section' => $section,
            'lesson' => $lesson,
        ]);
    }

    public function previewLesson(Course $course, Lesson $lesson): View
    {
        Gate::authorize('updateAsInstructor', $course);
        abort_if((int) $lesson->course_id !== (int) $course->id || $lesson->archived_at !== null, 404);

        $lesson->load([
            'section:id,title',
            'assets' => function ($query): void {
                $query->whereNull('archived_at')
                    ->orderByDesc('order_index')
                    ->orderByDesc('id');
            },
        ]);

        return view('instructor.courses.lesson-preview', [
            'course' => $course,
            'lesson' => $lesson,
            'videoAsset' => $lesson->assets->firstWhere('kind', 'video'),
            'documentAsset' => $lesson->assets->firstWhere('kind', 'document'),
        ]);
    }

    public function lessonAsset(Course $course, Lesson $lesson, LessonAsset $asset): StreamedResponse
    {
        Gate::authorize('updateAsInstructor', $course);
        abort_if(
            (int) $lesson->course_id !== (int) $course->id
            || $lesson->archived_at !== null
            || (int) $asset->lesson_id !== (int) $lesson->id
            || $asset->archived_at !== null,
            404
        );

        return $this->lessonAssets->stream($asset);
    }

    public function update(SaveCourseDraftRequest $request, Course $course): RedirectResponse
    {
        $saved = $this->service->save(
            $request->user(),
            $request->safe()->except(['thumbnail']),
            $request->file('thumbnail'),
            $course,
        );

        return redirect()->route('instructor.courses.edit', $saved)
            ->with('status', 'Đã lưu bản nháp.');
    }

    public function thumbnail(Course $course): StreamedResponse
    {
        Gate::authorize('viewThumbnail', $course);
        abort_unless(is_string($course->thumbnail), 404);

        return $this->thumbnails->stream($course->thumbnail);
    }

    private function form(Course $course): View
    {
        return view('instructor.courses.form', [
            'course' => $course,
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
        ]);
    }
}
