<?php

namespace App\Filament\Support;

use App\Services\CoursePublicationValidator;

class CourseCurriculumPreview
{
    /**
     * @return list<array{title: string, description: ?string, lessons: list<array{order_index: int, title: string, media_type: string, duration: int, content_summary: string}>}>
     */
    public static function sections(mixed $snapshot): array
    {
        $sections = [];
        foreach (array_filter((array) ($snapshot['sections'] ?? []), 'is_array') as $section) {
            $position = (int) ($section['order_index'] ?? count($sections) + 1);
            $title = is_string($section['title'] ?? null) ? $section['title'] : 'Chưa có tiêu đề';
            $lessons = [];

            foreach (array_filter((array) ($section['lessons'] ?? []), 'is_array') as $lesson) {
                $video = ($lesson['media_type'] ?? null) === 'video';
                $assets = collect($lesson['assets'] ?? []);
                $videoCount = $assets->where('kind', 'video')->count();
                $text = CoursePublicationValidator::lessonText($lesson['content'] ?? null);
                $lessons[] = [
                    'order_index' => (int) ($lesson['order_index'] ?? count($lessons) + 1),
                    'title' => is_string($lesson['title'] ?? null) ? $lesson['title'] : 'Chưa có tiêu đề',
                    'media_type' => $video ? 'video' : 'text',
                    'duration' => (int) ($lesson['duration'] ?? 0),
                    'content_summary' => $video
                        ? ($videoCount ? "{$videoCount} video ({$assets->count()} tệp đính kèm)" : 'Thiếu tệp video')
                        : ($text === '' ? 'Chưa có nội dung' : $text),
                ];
            }

            $sections[] = [
                'title' => "Chương {$position}: {$title}",
                'description' => is_string($section['description'] ?? null) ? $section['description'] : null,
                'lessons' => $lessons,
            ];
        }

        return $sections;
    }
}
