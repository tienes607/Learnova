<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListInstructorCoursesRequest;
use App\Http\Requests\SaveCourseDraftRequest;
use App\Http\Requests\SubmitCourseForReviewRequest;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAsset;
use App\Models\Section;
use App\Services\CourseBasicService;
use App\Services\CoursePublicationService;
use App\Services\CourseThumbnailStorage;
use App\Services\InstructorCourseListService;
use App\Services\InstructorRevenueSummary;
use App\Services\LessonAssetStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CourseController extends Controller
{
    public function __construct(
        private CourseBasicService $service,
        private CourseThumbnailStorage $thumbnails,
        private InstructorCourseListService $listService,
        private LessonAssetStorage $lessonAssets,
        private CoursePublicationService $publicationService,
        private InstructorRevenueSummary $revenueSummary,
    ) {}

    public function index(ListInstructorCoursesRequest $request): View
    {
        Gate::authorize('viewAnyAsInstructor', Course::class);

        $filters = $request->filters();
        $instructor = $request->user('web');
        $canViewRevenue = $instructor->hasPermission('payouts.view-own');
        $canReceivePayouts = $instructor->hasPermission('payouts.receive');

        $revenueOverview = [
            'visible' => false,
            'requires_review' => false,
            'payouts_blocked' => false,
            'can_receive_payouts' => $canReceivePayouts,
            'can_activate_demo_wallet' => false,
            'demo_wallet_code' => null,
            'demo_wallet_balance' => null,
            'payout_account' => [],
            'earned' => null,
            'paid' => null,
            'available' => null,
            'pending_payout' => null,
        ];

        if ($canViewRevenue) {
            $summary = $this->revenueSummary->calculate($instructor);
            $sandbox = $this->revenueSummary->environment() === 'sandbox';
            $demoWallet = $sandbox ? $instructor->demoWallet()->first() : null;

            $revenueOverview = [
                'visible' => true,
                'requires_review' => $summary['requires_review'],
                'payouts_blocked' => $summary['payouts_blocked'],
                'can_receive_payouts' => $canReceivePayouts,
                'can_activate_demo_wallet' => $sandbox && $canReceivePayouts && $demoWallet === null,
                'demo_wallet_code' => $demoWallet?->code,
                'demo_wallet_balance' => $demoWallet !== null ? $this->revenueSummary->formatAmount($demoWallet->balance()) : null,
                'payout_account' => Arr::only($instructor->payout_account ?? [], ['bank_name', 'account_number', 'account_holder']),
                'earned' => $this->revenueSummary->formatAmount($summary['earned']),
                'paid' => $this->revenueSummary->formatAmount($summary['paid']),
                'available' => $this->revenueSummary->formatAmount($summary['available']),
                'pending_payout' => $this->revenueSummary->formatAmount($summary['pending_payout']),
            ];
        }

        return view('instructor.courses.index', [
            'courses' => $this->listService->paginate($instructor, $filters),
            'summary' => $this->listService->summary($instructor),
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'filters' => $filters,
            'revenueOverview' => $revenueOverview,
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

    public function publication(Course $course): View
    {
        Gate::authorize('viewPublicationAsInstructor', $course);

        $publication = $this->publicationService->buildPublicationViewData($course);

        return view('instructor.courses.publication', [
            'publication' => $publication,
        ]);
    }

    public function submitForReview(SubmitCourseForReviewRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('submitForReviewAsInstructor', $course);

        $submission = $this->publicationService->submit(
            $request->user(),
            $course,
            (int) $request->validated('content_version'),
        );

        return redirect()
            ->route('instructor.courses.publication', $course)
            ->with('status', sprintf(
                'Đã gửi phiên bản v%d chờ quản trị viên xét duyệt.',
                $submission->revision?->version_no ?? 1,
            ));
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

        $videoAsset = $lesson->assets->firstWhere('kind', 'video');
        $documentAsset = $lesson->assets->firstWhere('kind', 'document');
        $videoPreviewUrl = null;

        if ($videoAsset !== null) {
            if ($this->lessonAssets->isS3Disk($videoAsset->storage_disk)
                && LessonAssetStorage::isManagedPath($videoAsset->object_key)) {
                try {
                    if ($this->lessonAssets->exists($videoAsset->storage_disk, $videoAsset->object_key)) {
                        $videoPreviewUrl = $this->lessonAssets->temporaryUrl(
                            $videoAsset->storage_disk,
                            $videoAsset->object_key,
                            $videoAsset->kind,
                            $videoAsset->mime_type,
                            $videoAsset->original_name,
                            $videoAsset->object_version,
                            download: false,
                        )['url'];
                    }
                } catch (Throwable $exception) {
                    Log::warning('Instructor lesson preview S3 URL failed.', [
                        'course_id' => $course->id,
                        'lesson_id' => $lesson->id,
                        'asset_id' => $videoAsset->id,
                        'disk' => $videoAsset->storage_disk,
                        'exception' => $exception::class,
                    ]);
                    $videoPreviewUrl = null;
                }
            } else {
                $videoPreviewUrl = route('instructor.courses.lessons.assets.show', [$course, $lesson, $videoAsset]);
            }
        }

        return view('instructor.courses.lesson-preview', [
            'course' => $course,
            'lesson' => $lesson,
            'videoAsset' => $videoAsset,
            'videoPreviewUrl' => $videoPreviewUrl,
            'documentAsset' => $documentAsset,
        ]);
    }

    public function lessonAsset(Request $request, Course $course, Lesson $lesson, LessonAsset $asset): StreamedResponse|Response
    {
        Gate::authorize('updateAsInstructor', $course);
        abort_if(
            (int) $lesson->course_id !== (int) $course->id
            || $lesson->archived_at !== null
            || (int) $asset->lesson_id !== (int) $lesson->id
            || $asset->archived_at !== null,
            404
        );

        return $this->lessonAssets->stream($asset, $request);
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
