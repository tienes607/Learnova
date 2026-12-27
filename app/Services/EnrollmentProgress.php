<?php

namespace App\Services;

use App\Models\Enrollment;
use Illuminate\Support\Collection;

final readonly class EnrollmentProgress
{
    /** @var Collection<int, array{title: string, status: string, completed_at: ?\DateTimeInterface, last_accessed_at: ?\DateTimeInterface}> */
    public Collection $lessons;

    public int $completed;

    public function __construct(Enrollment $enrollment, private bool $current = false)
    {
        $this->lessons = $this->lessonDetails($enrollment);
        $this->completed = $this->lessons->whereNotNull('completed_at')->count();
    }

    public function summary(): string
    {
        $total = $this->lessons->count();
        if ($total === 0) {
            return 'Chưa có bài học';
        }

        return sprintf('%d/%d bài · %d%%', $this->completed, $total, (int) round(100 * $this->completed / $total));
    }

    /** @return Collection<int, array{title: string, status: string, completed_at: ?\DateTimeInterface, last_accessed_at: ?\DateTimeInterface}> */
    private function lessonDetails(Enrollment $record): Collection
    {
        $revision = $this->current ? $record->course?->publishedRevision : $record->grant?->grantedRevision;
        if (! $revision || $revision->course_id !== $record->course_id) {
            return collect();
        }

        $progress = $record->progress->keyBy('lesson_id');
        $lessons = collect();

        foreach ($revision->content_snapshot['sections'] ?? [] as $section) {
            foreach ($section['lessons'] ?? [] as $lesson) {
                $id = (int) ($lesson['lesson_id'] ?? 0);
                if ($id < 1) {
                    continue;
                }

                $entry = $progress->get($id);
                $completed = $entry?->is_completed && ($this->current || $entry->completed_revision_id === $revision->id);
                $accessedAt = ($this->current || $entry?->last_revision_id === $revision->id) ? $entry?->last_accessed_at : null;
                $lessons->put($id, [
                    'title' => ($section['title'] ?? '').' · '.($lesson['title'] ?? "Bài #{$id}"),
                    'status' => $completed ? 'Đã hoàn thành' : ($accessedAt ? 'Đang học' : 'Chưa hoàn thành'),
                    'completed_at' => $completed ? $entry->completed_at : null,
                    'last_accessed_at' => $accessedAt,
                ]);
            }
        }

        return $lessons;
    }
}
