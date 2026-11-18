<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Section> */
class SectionFactory extends Factory
{
    protected $model = Section::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'title' => fake()->randomElement(['Làm quen và chuẩn bị', 'Thực hành dự án']),
            'description' => 'Các bài học được sắp xếp từ nền tảng tới thực hành.',
            'order_index' => 1,
        ];
    }
}
