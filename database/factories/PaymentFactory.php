<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => fn () => throw new \LogicException('Use Payment::factory()->forOrder($order).'),
            'provider' => 'momo', 'environment' => 'sandbox', 'merchant_account' => 'learnova-demo',
            'request_id' => (string) Str::uuid(),
            'provider_order_id' => 'DEMO-'.Str::uuid(),
            'status' => 'pending',
        ];
    }

    public function forOrder(Order $order): static
    {
        return $this->state(fn (): array => ['order_id' => $order->id, 'amount' => $order->amount, 'currency' => $order->currency]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => 'failed', 'result_code' => '1006']);
    }
}
