<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Lesson> */
class LessonFactory extends Factory
{
    protected $model = Lesson::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'course_id' => fn (array $attributes): int => Section::findOrFail($attributes['section_id'])->course_id,
            'title' => 'Bài thực hành: '.fake()->words(3, true),
            'media_type' => 'text',
            'content' => 'Đọc mục tiêu, thực hiện ví dụ và ghi lại kết quả trước khi đánh dấu hoàn thành.',
            'duration' => 0,
            'order_index' => 1,
        ];
    }
}
