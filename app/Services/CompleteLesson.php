<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CompleteLesson
{
    public function handle(User $learner, Course $course, Lesson $lesson): void
    {
        DB::transaction(function () use ($learner, $course, $lesson): void {
            $enrollment = $learner->enrollments()->whereBelongsTo($course)->lockForUpdate()->firstOrFail();
            $grant = $enrollment->grant()->whereNull('revoked_at')->lockForUpdate()->firstOrFail();
            $revision = $grant->grantedRevision()->whereBelongsTo($course)->grantedTo($learner)->firstOrFail();

            $lessonIds = data_get($revision->content_snapshot, 'sections.*.lessons.*.lesson_id', []);
            abort_unless($lesson->course_id === $course->id && in_array((string) $lesson->id, array_map('strval', $lessonIds), true), 404);

            $progress = $enrollment->progress()->whereBelongsTo($lesson)->first() ?? new LessonProgress;
            if ($progress->is_completed && $progress->completed_revision_id === $revision->id) {
                return;
            }

            $enrollment->markStarted();
            $now = now();
            $progress->forceFill([
                'lesson_id' => $lesson->id,
                'is_completed' => true,
                'completed_at' => $now,
                'completion_method' => 'manual',
                'completed_revision_id' => $revision->id,
                'last_accessed_at' => $now,
                'last_revision_id' => $revision->id,
            ]);
            $enrollment->progress()->save($progress);
        });
    }
}
