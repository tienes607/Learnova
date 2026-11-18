<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'LearnovaDemo!2026',
            'role' => 'student',
            'status' => 'active',
            'email_verified_at' => now(),
        ];
    }

    public function instructor(): static
    {
        return $this->state(fn (): array => ['role' => 'instructor', 'bio' => 'Giảng viên hướng dẫn thực hành qua các dự án thực tế.']);
    }

    public function admin(): static
    {
        return $this->state(fn (): array => ['role' => 'admin']);
    }

    public function locked(): static
    {
        return $this->state(fn (): array => ['status' => 'locked']);
    }
}
