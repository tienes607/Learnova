<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

<<<<<<< HEAD
/**
 * @extends Factory<User>
 */
=======
/** @extends Factory<User> */
>>>>>>> origin/feat/learnova-models-du-lieu-mau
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
<<<<<<< HEAD
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'student',
            'status' => 'active',
=======
>>>>>>> origin/feat/learnova-models-du-lieu-mau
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
