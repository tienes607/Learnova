<?php

namespace App\Filament\Support;

use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Services\AdminDashboardNavigationMetrics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ReconciliationCases
{
    public const GROUPS = [
        'unverified' => ['Chưa xác định', 'Kiểm tra kết quả trên VNPAY. Đơn hết hạn vẫn có thể nhận kết quả thanh toán.'],
        'late' => ['Thanh toán muộn', 'Đối chiếu thời hạn và trạng thái đơn trước khi cấp quyền học hoặc ghi nhận hoàn tiền bên ngoài.'],
        'duplicate' => ['Thanh toán trùng', 'Đơn đã có giao dịch khác hoặc học viên đã có quyền học. Kiểm tra chứng từ hoàn tiền trước khi ghi nhận.'],
        'unallocated' => ['Chưa chia doanh thu', 'Kiểm tra chính sách có hiệu lực tại thời điểm VNPAY ghi nhận thanh toán.'],
        'payout' => ['Chi trả cần kiểm tra', 'Giữ nguyên khoản tiền chờ đối soát. Người phụ trách kiểm tra kết quả trước khi xác nhận, tránh chuyển lại.'],
        'resolved' => ['Thanh toán đã đối soát', 'Xem kết quả xác minh qua truy vấn VNPAY và các quyết định đối soát của quản trị viên.'],
        'payout_history' => ['Chi trả đã đối soát', 'Các lệnh đã đóng sau khi đối soát hoặc xác minh bằng truy vấn VNPAY.'],
    ];

    /** @return array<string, Builder> */
    public static function queries(): array
    {
        $queries = [];
        if (Gate::allows('viewAny', Order::class)) {
            $payments = Payment::query()->where('provider', 'vnpay')->where('environment', Payment::revenueEnvironment());
            $required = (clone $payments)->where('reconciliation_status', 'required');
            $queries['unverified'] = (clone $payments)->where('reconciliation_status', 'none')
                ->whereIn('status', ['pending', 'processing', 'unknown']);
            $queries['late'] = (clone $required)->whereHas('order', fn (Builder $orders): Builder => $orders
                ->whereNull('settled_payment_id')->whereNotExists(self::courseGrant()));
            $queries['duplicate'] = (clone $required)->whereHas('order', fn (Builder $orders): Builder => $orders
                ->where(fn (Builder $other): Builder => $other->whereColumn('settled_payment_id', '!=', 'payments.id')
                    ->orWhere(fn (Builder $unsettled): Builder => $unsettled->whereNull('settled_payment_id')
                        ->whereExists(self::courseGrant()))));
            $queries['unallocated'] = (clone $required)->whereHas('settledOrder')->doesntHave('allocation');
            $queries['resolved'] = (clone $payments)->where(fn (Builder $closed): Builder => $closed
                ->where('reconciliation_status', 'resolved')
                ->orWhere(fn (Builder $verified): Builder => $verified->where('reconciliation_status', 'none')
                    ->whereIn('status', ['succeeded', 'failed'])->where('verification_source', 'query')
                    ->whereNotNull('verified_at')->has('verifiedQueryNotifications')));
        }

        if (Gate::allows('viewAny', Payout::class)) {
            $queries['payout'] = app(AdminDashboardNavigationMetrics::class)->pendingPayouts()->where('status', '!=', 'requested');
            $queries['payout_history'] = Payout::query()->where('environment', Payment::revenueEnvironment())
                ->whereNotIn('status', Payout::OPEN_STATUSES)
                ->where(fn (Builder $closed): Builder => $closed
                    ->whereHas('auditLogs', fn (Builder $events): Builder => $events
                        ->whereIn('action', ['payout.reconciliation_requested', 'payout.late_success'])
                        ->orWhere('from_status', 'unknown'))
                    ->orWhereHas('notifications', fn (Builder $responses): Builder => $responses
                        ->where('source', 'query')->where('verification_status', 'valid')->where('processing_status', 'applied')));
        }

        return $queries;
    }

    /** @return Builder<Enrollment> */
    public static function courseGrant(): Builder
    {
        return Enrollment::query()->whereColumn('enrollments.user_id', 'orders.user_id')
            ->whereColumn('enrollments.course_id', 'orders.course_id')->has('grant');
    }
}
