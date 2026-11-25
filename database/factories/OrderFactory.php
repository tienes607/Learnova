<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'course_id' => fn () => throw new \LogicException('Use Order::factory()->forCourse($course, $buyer) with a published paid course.'),
            'order_number' => 'DEMO-'.Str::uuid(),
            'checkout_key' => (string) Str::uuid(),
            'status' => 'pending',
            'currency' => 'VND',
            'created_at' => now()->startOfSecond(),
            'expires_at' => fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['created_at'])->addMinutes(30),
        ];
    }

    public function forCourse(Course $course, User $buyer): static
    {
        if ($course->status !== 'published' || $course->published_revision_id === null || $course->blocked_at !== null || $course->trashed() || $buyer->id === $course->instructor_id || (int) $course->price <= 0) {
            throw new \InvalidArgumentException('An order needs an available paid course and a different buyer.');
        }

        return $this->state(fn (): array => [
            'course_id' => $course->id, 'user_id' => $buyer->id, 'instructor_id' => $course->instructor_id,
            'purchased_revision_id' => $course->published_revision_id,
            'course_title' => $course->publishedRevision->title,
            'list_price' => $course->price,
            'discount_amount' => (int) $course->price - (int) $course->effective_price,
            'amount' => $course->effective_price,
        ]);
    }
}
