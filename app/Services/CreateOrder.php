<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOrder
{
    public function handle(User $buyer, Course $course, string $checkoutKey): ?Order
    {
        return DB::transaction(function () use ($buyer, $course, $checkoutKey): ?Order {
            // Checkout and IPN lock the buyer first, serializing purchases with settlement.
            $buyer = User::query()->lockForUpdate()->find($buyer->getKey());
            $course = Course::query()->sharedLock()->find($course->getKey());

            if ($buyer === null || $course === null || $buyer->cannot('purchase', $course)) {
                return null;
            }

            $existing = $buyer->orders()->where('checkout_key', $checkoutKey)->first();
            if ($existing !== null) {
                return $existing->course_id === $course->getKey() ? $existing : null;
            }

            if ($course->currency !== 'VND' || ! VnpayGateway::supportsAmount($course->effective_price)
                || $buyer->enrollments()->whereBelongsTo($course)->has('grant')->exists()) {
                return null;
            }

            $revision = $course->publishedRevision()->first(['id', 'title']);
            if ($revision === null) {
                return null;
            }

            $createdAt = now()->toImmutable();
            $timestamp = $createdAt->format('Y-m-d H:i:s.u');
            $buyer->orders()->whereBelongsTo($course)
                ->where('status', 'pending')
                ->where('expires_at', '>', $timestamp)
                ->whereDoesntHave('payments', fn (Builder $payments): Builder => $payments->blockingRetry())
                ->update(['status' => 'cancelled', 'cancelled_at' => $timestamp]);

            $order = new Order;
            $order->forceFill([
                'user_id' => $buyer->getKey(),
                'course_id' => $course->getKey(),
                'instructor_id' => $course->instructor_id,
                'order_number' => 'LN-'.Str::ulid(),
                'checkout_key' => $checkoutKey,
                'course_title' => $revision->title,
                'purchased_revision_id' => $revision->getKey(),
                'list_price' => $course->price,
                'discount_amount' => (int) $course->price - (int) $course->effective_price,
                'amount' => $course->effective_price,
                'currency' => $course->currency,
                'status' => 'pending',
                'created_at' => $createdAt,
                'expires_at' => $createdAt->addMinutes(60),
            ])->save();

            return $order;
        }, attempts: 3);
    }
}
