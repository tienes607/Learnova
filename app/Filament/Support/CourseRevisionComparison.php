<?php

namespace App\Filament\Support;

use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class CourseRevisionComparison
{
    /** @return array{version: int, reason: ?string, comparisons: list<array>}|null */
    public static function forSubmission(?CourseSubmission $pending): ?array
    {
        if ($pending?->status !== 'pending' || ! $pending->course) {
            return null;
        }

        Gate::authorize('view', $pending->course);
        $previous = $pending->course->submissions()
            ->where('submitted_by', $pending->submitted_by)
            ->where('id', '<', $pending->id)
            ->whereIn('status', ['approved', 'rejected'])
            ->latest('id')->first();
        $publishedId = $pending->course->published_revision_id;
        $bases = array_unique(array_filter([$previous?->revision_id, $publishedId]));
        if (! $bases) {
            return null;
        }

        $current = self::index($pending->revision);
        $comparisons = [];
        $revisions = $pending->course->revisions()->whereKey($bases)->with('category:id,name')->get()->keyBy('id');
        foreach ($bases as $id) {
            $revision = $revisions->get($id);
            if (! $revision || $revision->is($pending->revision)) {
                continue;
            }

            $base = self::index($revision);
            $comparisons[] = [
                'label' => ($id === $publishedId ? 'Bản đã duyệt' : 'Lần gửi trước').' · v'.$revision->version_no,
                'before' => $base['summary'],
                'after' => $current['summary'],
                'chapters' => self::changes($base['chapters'], $current['chapters']),
                'lessons' => self::changes($base['lessons'], $current['lessons']),
                'fields' => self::changedFields($base['fields'], $current['fields']),
            ];
        }

        return $comparisons ? [
            'version' => $pending->revision->version_no,
            'reason' => $previous?->status === 'rejected' ? $previous->reason : null,
            'comparisons' => $comparisons,
        ] : null;
    }

    /** @return array{summary: array<string, int|string>, fields: array, chapters: array, lessons: array} */
    private static function index(CourseRevision $revision): array
    {
        $snapshot = $revision->content_snapshot;
        $chapters = $lessons = [];
        $videos = $documents = 0;
        foreach (array_values(array_filter((array) ($snapshot['sections'] ?? []), 'is_array')) as $i => $section) {
            $sectionId = is_scalar($section['section_id'] ?? null) ? $section['section_id'] : 'section-'.$i;
            $position = (int) ($section['order_index'] ?? $i + 1);
            $title = is_string($section['title'] ?? null) ? $section['title'] : 'Chưa có tiêu đề';
            $chapters[$sectionId] = [
                'name' => $position.'. '.$title,
                'fields' => ['tiêu đề' => $title, 'mô tả' => $section['description'] ?? '', 'vị trí' => $position],
            ];
            foreach (array_values(array_filter((array) ($section['lessons'] ?? []), 'is_array')) as $j => $lesson) {
                $lessonId = is_scalar($lesson['lesson_id'] ?? null) ? $lesson['lesson_id'] : $sectionId.'-'.$j;
                $order = (int) ($lesson['order_index'] ?? $j + 1);
                $lessonTitle = is_string($lesson['title'] ?? null) ? $lesson['title'] : 'Chưa có tiêu đề';
                $files = [];
                foreach (array_filter((array) ($lesson['assets'] ?? []), 'is_array') as $asset) {
                    $videos += (int) (($asset['kind'] ?? null) === 'video');
                    $documents += (int) (($asset['kind'] ?? null) === 'document');
                    $files[] = Arr::only($asset, ['asset_id', 'kind', 'object_key', 'object_version', 'original_name', 'sha256', 'order_index']);
                }

                $lessons[$lessonId] = [
                    'name' => $position.'.'.$order.' '.$lessonTitle,
                    'fields' => [
                        'tiêu đề' => $lessonTitle,
                        'vị trí' => [(string) $sectionId, $order],
                        'nội dung' => $lesson['content'] ?? '',
                        'loại bài' => $lesson['media_type'] ?? '',
                        'thời lượng' => $lesson['duration'] ?? 0,
                        'tệp đính kèm' => $files,
                    ],
                ];
            }
        }

        return [
            'summary' => [
                'Tiêu đề' => $revision->title,
                'Danh mục' => $revision->category?->name ?? '—',
                'Chương' => count($chapters), 'Bài học' => count($lessons),
                'Video' => $videos, 'Tài liệu' => $documents,
            ],
            'fields' => [
                'Ảnh bìa' => $revision->thumbnail, 'Trình độ' => $revision->level,
                'Mô tả ngắn' => $snapshot['short_description'] ?? null, 'Mô tả' => $snapshot['description'] ?? null,
                'Mục tiêu' => $snapshot['objectives'] ?? null, 'Yêu cầu' => $snapshot['prerequisites'] ?? null,
            ],
            'chapters' => $chapters,
            'lessons' => $lessons,
        ];
    }

    /** @return list<string> */
    private static function changedFields(array $before, array $after): array
    {
        return array_keys(array_filter($after, fn (mixed $value, string $key): bool => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param  array<array-key, array{name: string, fields: array}>  $before
     * @param  array<array-key, array{name: string, fields: array}>  $after
     * @return list<array{before: ?string, after: ?string, status: string, changes: list<string>}>
     */
    private static function changes(array $before, array $after): array
    {
        $rows = [];
        foreach (array_keys($after + $before) as $id) {
            $changes = isset($before[$id], $after[$id])
                ? self::changedFields($before[$id]['fields'], $after[$id]['fields']) : [];
            $rows[] = [
                'before' => $before[$id]['name'] ?? null,
                'after' => $after[$id]['name'] ?? null,
                'status' => match (true) {
                    ! isset($before[$id]) => 'Thêm',
                    ! isset($after[$id]) => 'Xóa',
                    $changes !== [] => 'Sửa',
                    default => 'Giữ nguyên',
                },
                'changes' => $changes,
            ];
        }

        return $rows;
    }
}
