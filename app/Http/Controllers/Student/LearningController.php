<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\MediaDeliveryUnavailableException;
use App\Exceptions\StaleCourseRevisionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\CompleteLessonRequest;
use App\Http\Requests\Student\RefreshLessonMediaUrlRequest;
use App\Http\Requests\Student\SaveLessonProgressRequest;
use App\Models\Course;
use App\Services\CourseThumbnailStorage;
use App\Services\LearningService;
use App\Services\LessonMediaAccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LearningController extends Controller
{
    public function __construct(
        private readonly LearningService $learningService,
        private readonly LessonMediaAccessService $mediaAccess,
        private readonly CourseThumbnailStorage $thumbnails,
    ) {}

    public function index(Request $request): View
    {
        $filter = is_string($request->query('status')) ? $request->query('status') : null;
        $data = $this->learningService->myCourses($request->user(), $filter);

        return view('student.learning.index', [
            'learning' => $data,
        ]);
    }

    public function show(Request $request, Course $course): View
    {
        Gate::authorize('learn', $course);

        $workspace = $this->learningService->loadLessonPage($request->user(), $course);

        return view('student.learning.show', [
            'workspace' => $workspace,
        ]);
    }

    public function showLesson(Request $request, Course $course, int $lessonId): View
    {
        Gate::authorize('learn', $course);

        $workspace = $this->learningService->loadLessonPage($request->user(), $course, $lessonId);

        return view('student.learning.show', [
            'workspace' => $workspace,
        ]);
    }

    public function mediaUrl(RefreshLessonMediaUrlRequest $request, Course $course, int $lessonId): JsonResponse
    {
        Gate::authorize('learn', $course);

        $revisionId = (int) $request->validated('revision_id');

        try {
            $resolved = $this->learningService->resolveLessonSnapshotForMedia($course, $lessonId, $revisionId);
            $videoSource = $this->mediaAccess->issueVideoSource($course, $resolved['revision'], $resolved['lesson']);

            if ($videoSource === null) {
                return response()->json([
                    'message' => 'Bài học này không có video đính kèm.',
                ], 404);
            }

            return response()->json($videoSource, 200, [
                'Cache-Control' => 'private, no-store',
            ]);
        } catch (StaleCourseRevisionException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'current_revision_id' => $exception->currentRevisionId,
            ], 409);
        } catch (MediaDeliveryUnavailableException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }
    }

    public function streamLocalAsset(Request $request, Course $course, int $lessonId, string $assetId): StreamedResponse|Response
    {
        Gate::authorize('learn', $course);

        $expectedRevision = $request->query('rev');
        $expectedRevisionId = is_numeric($expectedRevision) ? (int) $expectedRevision : null;

        try {
            $resolved = $this->learningService->resolveLessonSnapshotForMedia($course, $lessonId, $expectedRevisionId);
        } catch (StaleCourseRevisionException) {
            abort(409, 'Nội dung khóa học đã được cập nhật. Vui lòng tải lại trang.');
        }

        return $this->mediaAccess->streamLocalVideoAsset($request, $resolved['lesson'], $assetId);
    }

    public function downloadDocument(Request $request, Course $course, int $lessonId, string $assetId): RedirectResponse|StreamedResponse|Response
    {
        Gate::authorize('learn', $course);

        $resolved = $this->learningService->resolveLessonSnapshotForMedia($course, $lessonId);
        $download = $request->query('disposition') !== 'inline';

        try {
            return $this->mediaAccess->deliverDocument($request, $course, $resolved['lesson'], $assetId, $download);
        } catch (MediaDeliveryUnavailableException $exception) {
            abort($exception->statusCode, $exception->getMessage());
        }
    }

    public function thumbnail(Course $course): StreamedResponse
    {
        Gate::authorize('learn', $course);

        $revision = $course->publishedRevision;
        $path = $revision?->thumbnail;
        abort_unless(is_string($path) && CourseThumbnailStorage::isManagedPath($path), 404);

        return $this->thumbnails->stream($path);
    }

    public function saveProgress(SaveLessonProgressRequest $request, Course $course, int $lessonId): JsonResponse
    {
        Gate::authorize('learn', $course);

        $validated = $request->validated();

        try {
            $result = $this->learningService->saveProgress(
                $request->user(),
                $course,
                $lessonId,
                (int) $validated['revision_id'],
                (int) $validated['position_seconds'],
            );

            return response()->json($result, 200, [
                'Cache-Control' => 'private, no-store',
            ]);
        } catch (StaleCourseRevisionException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'current_revision_id' => $exception->currentRevisionId,
            ], 409);
        }
    }

    public function completeLesson(CompleteLessonRequest $request, Course $course, int $lessonId): JsonResponse|RedirectResponse
    {
        Gate::authorize('learn', $course);

        $validated = $request->validated();
        $revisionId = (int) $validated['revision_id'];
        $watchedSeconds = isset($validated['watched_seconds']) ? (float) $validated['watched_seconds'] : null;
        $durationSeconds = isset($validated['duration_seconds']) ? (float) $validated['duration_seconds'] : null;
        $videoEnded = (bool) ($validated['video_ended'] ?? false);

        try {
            $result = $this->learningService->markLessonCompleted(
                $request->user(),
                $course,
                $lessonId,
                $revisionId,
                $watchedSeconds,
                $durationSeconds,
                $videoEnded,
            );

            if ($request->expectsJson()) {
                return response()->json($result, 200, [
                    'Cache-Control' => 'private, no-store',
                ]);
            }

            return redirect()
                ->route('learning.lessons.show', [$course, $lessonId])
                ->with('status', 'Đã đánh dấu hoàn thành bài học.');
        } catch (StaleCourseRevisionException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'current_revision_id' => $exception->currentRevisionId,
                ], 409);
            }

            return redirect()
                ->route('learning.show', $course)
                ->with('error', $exception->getMessage());
        }
    }
}
