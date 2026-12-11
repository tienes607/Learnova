<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListInstructorCoursesRequest;
use App\Http\Requests\SaveCourseDraftRequest;
use App\Models\Category;
use App\Models\Course;
use App\Services\CourseBasicService;
use App\Services\CourseThumbnailStorage;
use App\Services\InstructorCourseListService;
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
    ) {}

    public function index(ListInstructorCoursesRequest $request): View
    {
        Gate::authorize('viewAny', Course::class);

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
        Gate::authorize('create', Course::class);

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
        Gate::authorize('update', $course);

        return $this->form($course);
    }

    public function curriculum(Course $course): View
    {
        Gate::authorize('update', $course);

        return view('instructor.courses.curriculum', [
            'course' => $course,
        ]);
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
