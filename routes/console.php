<?php

use App\Models\Order;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('orders:expire', function (): void {
    $timestamp = now()->format('Y-m-d H:i:s.u');
    Order::query()->where('status', 'pending')->where('expires_at', '<=', $timestamp)
        ->update(['status' => 'expired', 'expired_at' => $timestamp]);
})->purpose('Đánh dấu đơn quá hạn thanh toán')->everyMinute()->withoutOverlapping();
