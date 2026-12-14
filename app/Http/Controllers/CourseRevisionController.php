<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseRevision;
use App\Services\LessonAssetStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as AssetResponse;

class CourseRevisionController extends Controller
{
    public function learn(Request $request, Course $course): Response
    {
        $revision = $course->revisions()->grantedTo($request->user())->firstOrFail();

        return $this->reader($revision, false);
    }

    public function preview(Request $request, CourseRevision $revision): Response
    {
        abort_unless($revision->canPreview($request->user()), 404);

        return $this->reader($revision, true);
    }

    private function reader(CourseRevision $revision, bool $preview): Response
    {
        return response()->view('student.courses.learn', [
            'revision' => $revision,
            'sections' => $revision->content_snapshot['sections'] ?? [],
            'preview' => $preview,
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
