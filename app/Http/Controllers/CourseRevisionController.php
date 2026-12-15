<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseRevision;
use App\Services\EnrollmentProgress;
use App\Services\LessonAssetStorage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as AssetResponse;

class CourseRevisionController extends Controller
{
    public function learn(Request $request, Course $course): Response
    {
        $student = $request->user();
        $enrollment = $student->enrollments()->whereBelongsTo($course)
            ->with([
                'grant.grantedRevision' => fn (BelongsTo $revision) => $revision->whereBelongsTo($course)->grantedTo($student),
                'progress',
            ])->firstOrFail();
        $revision = $enrollment->grant?->grantedRevision;
        abort_unless($revision, 404);

        $enrollment->markStarted();

        return $this->reader($revision, new EnrollmentProgress($enrollment));
    }

    public function preview(Request $request, CourseRevision $revision): Response
    {
        abort_unless($revision->canPreview($request->user()), 404);

        return $this->reader($revision);
    }

    private function reader(CourseRevision $revision, ?EnrollmentProgress $progress = null): Response
    {
        return response()->view('student.courses.learn', [
            'revision' => $revision,
            'sections' => $revision->content_snapshot['sections'] ?? [],
            'preview' => $progress === null,
            'progress' => $progress,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function asset(Request $request, CourseRevision $revision, string $asset, LessonAssetStorage $storage): AssetResponse
    {
        $viewer = $request->user();
        abort_unless($revision->canPreview($viewer)
            || CourseRevision::query()->whereKey($revision->id)->grantedTo($viewer)->exists(), 404);

        $file = collect($revision->content_snapshot['sections'] ?? [])
            ->pluck('lessons')->collapse()->pluck('assets')->collapse()
            ->first(fn (array $item): bool => (string) ($item['asset_id'] ?? '') === $asset);
        abort_unless($file, 404);

        return $storage->streamRevisionFile($revision->course_id, $file);
    }
}
