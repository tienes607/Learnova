<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class VnpayReconciliationMonitor
{
    public function __construct(private VnpayGateway $gateway) {}

    /** @return array{checked: int, confirmed: int}|null */
    public function run(ReconcileVnpayPayments $reconciliation): ?array
    {
        if (! $this->gateway->queryReady()) {
            $this->record('Thiếu cấu hình tra cứu VNPAY.');

            return null;
        }

        try {
            $result = $reconciliation->handle(null);
            $this->record(null, $result['checked'], $result['confirmed']);

            return $result;
        } catch (Throwable $exception) {
            $this->record('Lần chạy đối soát gần nhất gặp lỗi.');
            throw $exception;
        }
    }

    /** @return array{issue: ?string, description: string} */
    public function status(): array
    {
        $run = Cache::get($this->key());
        if (! $this->gateway->queryReady()) {
            return ['issue' => 'Thiếu cấu hình tra cứu VNPAY.', 'description' => 'Kiểm tra cấu hình cổng thanh toán.'];
        }
        if (! $run || $run['at']->lt(now()->subMinutes(5))) {
            return ['issue' => 'Chưa ghi nhận lần chạy trong 5 phút.', 'description' => 'Kiểm tra Laravel Scheduler và bộ nhớ đệm dùng chung.'];
        }

        return [
            'issue' => $run['issue'],
            'description' => $run['at']->diffForHumans().' · Đã kiểm tra '.$run['checked'].' · Xác minh '.$run['confirmed'],
        ];
    }

    private function record(?string $issue, int $checked = 0, int $confirmed = 0): void
    {
        $key = $this->key();
        if ($issue !== null && Cache::get($key.'.issue') !== $issue) {
            Log::warning('VNPAY reconciliation unavailable.', ['reason' => $issue]);
            Cache::put($key.'.issue', $issue, now()->addHour());
        } elseif ($issue === null && Cache::has($key.'.issue')) {
            Cache::forget($key.'.issue');
        }

        Cache::put($key, ['at' => now(), 'issue' => $issue, 'checked' => $checked, 'confirmed' => $confirmed], now()->addDay());
    }

    private function key(): string
    {
        return 'vnpay:scheduler:'.Payment::revenueEnvironment().':'.$this->gateway->merchantAccount();
    }
}
