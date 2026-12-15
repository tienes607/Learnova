<?php

use App\Models\Order;
use App\Services\ReconcileVnpayPayments;
use App\Services\VnpayGateway;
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

Artisan::command('payments:vnpay-reconcile {order? : Mã đơn hàng cần tra cứu ngay}', function (VnpayGateway $gateway, ReconcileVnpayPayments $reconciliation): int {
    $orderNumber = $this->argument('order');
    if (! $gateway->hasCredentials()) {
        if ($orderNumber !== null) {
            $this->error('Chưa cấu hình thông tin kết nối VNPAY.');

            return 1;
        }

        return 0;
    }

    ['checked' => $checked, 'confirmed' => $confirmed] = $reconciliation->handle($orderNumber);
    $this->info("Đã tra cứu {$checked} giao dịch. Đã xác minh kết quả {$confirmed} giao dịch.");

    return 0;
})->purpose('Tra cứu VNPAY cho giao dịch đang chờ xác minh')->everyMinute()->withoutOverlapping(5);
