<?php

namespace App\Filament\Support;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Gate;

class OrderActivityTimeline
{
    /** @return list<array{at: CarbonInterface, title: string, detail: string, color: string}> */
    public static function events(Order $order): array
    {
        Gate::authorize('view', $order);
        $order->loadMissing([
            'payments.notifications:id,payment_id,source,verification_status,processing_status,received_at',
            'payments.grant:id,payment_id,granted_at,revoked_at',
            'payments.allocation:id,payment_id,created_at',
            'payments.reconciler:id,name',
            'payments.auditLogs' => fn (HasMany $logs): HasMany => $logs->select('id', 'payment_id', 'action', 'occurred_at')
                ->whereIn('action', ['revenue.disputed', 'revenue.dispute_resolved'])->orderBy('id'),
        ]);

        $events = [];
        $add = static function (?CarbonInterface $at, string $title, string $detail = '', string $color = 'gray') use (&$events): void {
            if ($at !== null) {
                $events[] = compact('at', 'title', 'detail', 'color');
            }
        };
        $add($order->created_at, 'Học viên tạo đơn hàng', $order->order_number);
        $add($order->cancelled_at, 'Đơn hàng đã hủy', color: 'warning');
        if ($order->expired_at) {
            $add($order->expires_at, 'Đơn hàng hết hạn', color: 'warning');
        }

        foreach ($order->payments->sortBy('id') as $payment) {
            $reference = $payment->provider_order_id;
            $add($payment->created_at, 'Khởi tạo thanh toán '.strtoupper($payment->provider), $reference);

            foreach ($payment->notifications as $notification) {
                $source = PaymentDisplayStatus::verificationSourceLabel($notification->source, $payment->provider);
                $accepted = $notification->processing_status === 'applied' && $notification->verification_status === 'valid';
                $add($notification->received_at, 'Nhận phản hồi từ '.$source, $reference.' · '.match (true) {
                    $accepted => 'Đã xác minh và áp dụng',
                    $notification->processing_status === 'rejected' => 'Phản hồi bị từ chối',
                    default => 'Chờ xử lý',
                }, $accepted ? 'gray' : 'warning');
            }

            if ($payment->hasVerifiedGatewayResult()) {
                [$title, $color] = match ($payment->status) {
                    'succeeded' => ['Xác minh thanh toán thành công', 'success'],
                    'failed' => ['Xác minh thanh toán thất bại', 'danger'],
                    default => ['Cổng thanh toán đang xử lý', 'warning'],
                };
                $add($payment->verified_at, $title, $reference, $color);
            }

            $add($payment->grant?->granted_at, 'Cấp quyền học', $reference, 'success');
            $add($payment->grant?->revoked_at, 'Thu hồi quyền học', $reference, 'danger');
            $add($payment->allocation?->created_at, 'Phân bổ doanh thu', $reference, 'success');
            foreach ($payment->auditLogs as $event) {
                $held = $event->action === 'revenue.disputed';
                $add($event->occurred_at, $held ? 'Tạm giữ doanh thu do tranh chấp' : 'Đã giải quyết tranh chấp',
                    $reference, $held ? 'warning' : 'success');
            }
            if ($payment->reconciled_at) {
                $add($payment->reconciled_at, $payment->wasRefundedExternally() ? 'Ghi nhận hoàn tiền bên ngoài' : 'Hoàn tất đối soát',
                    implode(' · ', array_filter([$reference, $payment->reconciler?->name, $payment->reconciliation_reference])));
            }
        }

        usort($events, fn (array $left, array $right): int => $left['at'] <=> $right['at']);

        return $events;
    }
}
