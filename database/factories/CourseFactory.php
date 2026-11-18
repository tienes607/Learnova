<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Course> */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'instructor_id' => User::factory()->instructor(),
            'category_id' => Category::factory(),
            'title' => fake()->randomElement(['Laravel từ cơ bản đến thực hành', 'Thiết kế giao diện với Figma', 'Git cho lập trình viên']),
            'slug' => (string) Str::uuid(),
            'short_description' => 'Học từng bước, thực hành ngay sau mỗi bài.',
            'description' => 'Khóa học dành cho người mới, gồm hướng dẫn, bài tập và ví dụ ứng dụng.',
            'objectives' => 'Nắm kiến thức nền tảng và tự hoàn thành một dự án nhỏ.',
            'prerequisites' => 'Máy tính có kết nối Internet.',
            'level' => 'beginner', 'price' => 499000, 'sale_price' => null, 'status' => 'draft',
        ];
    }

    public function free(): static
    {
        return $this->state(fn (): array => ['price' => 0, 'sale_price' => null]);
    }
}
