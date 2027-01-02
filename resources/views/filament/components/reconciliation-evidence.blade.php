@use('App\Filament\Support\PaymentDisplayStatus')
@use('App\Models\Course')
@use('App\Models\Payout')

<div class="space-y-5 text-sm text-gray-700 dark:text-gray-200">
    <dl class="grid gap-3 rounded-xl bg-gray-50 p-4 sm:grid-cols-2 dark:bg-white/5">
        <div>
            <dt class="text-gray-500 dark:text-gray-400">Số tiền</dt>
            <dd class="font-semibold">{{ Course::formatVnd($record->amount) }}</dd>
        </div>
        <div>
            <dt class="text-gray-500 dark:text-gray-400">Mã giao dịch</dt>
            <dd class="break-all">{{ ($payment ? $record->provider_transaction_id : $record->external_reference) ?? 'Chưa có' }}</dd>
        </div>
        @if ($payment)
            <div class="sm:col-span-2">
                <dt class="text-gray-500 dark:text-gray-400">Kết quả xác minh</dt>
                <dd>{{ $record->hasVerifiedGatewayResult() ? match ($record->status) {
                    'succeeded' => 'Thanh toán thành công',
                    'failed' => 'Thanh toán thất bại',
                    default => 'Đang xử lý',
                } : 'Chưa xác minh' }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Đơn hàng · {{ $record->order->statusLabel() }}</dt>
                <dd>Hạn {{ $record->order->expires_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Thời điểm thanh toán theo VNPAY</dt>
                <dd>{{ $record->provider_paid_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') ?? 'Chưa xác định' }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Quyền học</dt>
                <dd>{{ $record->grant_exists ? 'Đã cấp từ giao dịch này' : ($record->has_course_grant ? 'Đã cấp từ nguồn khác' : 'Chưa cấp') }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Doanh thu giao dịch</dt>
                <dd>{{ $record->allocation_exists ? 'Đã phân bổ' : 'Chưa phân bổ' }}</dd>
            </div>
            @if ($record->reconciled_at)
                <div class="sm:col-span-2">
                    <dt class="text-gray-500 dark:text-gray-400">Kết luận đối soát</dt>
                    <dd class="font-semibold">{{ match ($record->reconciliation_outcome) {
                        'settled' => 'Đã xác nhận thanh toán và phân bổ doanh thu',
                        'duplicate_resolved_external' => 'Đã hoàn tiền giao dịch trùng bên ngoài',
                        'reversal_resolved_external' => 'Đã hoàn tiền bên ngoài',
                        'confirmed_failed' => 'Đã xác nhận thất bại',
                        default => 'Giữ nguyên kết quả',
                    } }}</dd>
                    <dd>{{ $record->reconciler?->name }} · {{ $record->reconciled_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</dd>
                    <dd class="break-all">Mã tham chiếu {{ $record->reconciliation_reference }}</dd>
                </div>
            @endif
        @else
            <div>
                <dt class="text-gray-500 dark:text-gray-400">{{ Payout::METHOD_LABELS[$record->method] }}</dt>
                <dd>{{ Payout::STATUS_LABELS[$record->status] }}</dd>
            </div>
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Biên nhận</dt>
                <dd>{{ $record->evidence_key ? 'Đã lưu biên nhận' : 'Chưa có biên nhận' }}</dd>
            </div>
            @if ($record->failure_reason)
                <div class="sm:col-span-2">
                    <dt class="text-gray-500 dark:text-gray-400">Lý do</dt>
                    <dd class="wrap-anywhere">{{ $record->failure_reason }}</dd>
                </div>
            @endif
        @endif
    </dl>

    @if ($payment || $record->method === Payout::VNPAY_SANDBOX)
        <section class="space-y-2">
            <h3 class="font-semibold text-gray-950 dark:text-white">Phản hồi VNPAY @if ($notifications->count() === 50) · 50 mục gần nhất @endif</h3>
            @forelse ($notifications as $notification)
                <div class="flex flex-wrap justify-between gap-x-4 gap-y-1">
                    <span>{{ $notification->received_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} · {{ PaymentDisplayStatus::verificationSourceLabel($notification->source, 'vnpay') }}</span>
                    <span>{{ match ($notification->verification_status) {
                        'valid' => 'Chữ ký hợp lệ', 'invalid' => 'Chữ ký không hợp lệ', default => 'Chờ xác minh',
                    } }} · {{ match ($notification->processing_status) {
                        'applied' => 'Đã áp dụng', 'rejected' => 'Từ chối', default => 'Chờ xử lý',
                    } }}</span>
                </div>
            @empty
                <p>Chưa nhận được phản hồi.</p>
            @endforelse
        </section>
    @endif

    <section class="space-y-2">
        <h3 class="font-semibold text-gray-950 dark:text-white">Nhật ký xử lý @if ($events->count() === 50) · 50 mục gần nhất @endif</h3>
        @forelse ($events as $event)
            <div>
                <p class="font-medium">{{ match ($event->action) {
                    'payment.refunded_external' => 'Ghi nhận hoàn tiền bên ngoài',
                    'payment.claimed' => 'Tiếp nhận đối soát',
                    'payment.confirmed_failed' => 'Xác nhận chưa thu tiền theo chứng từ',
                    'payment.late_success' => 'Mở lại đối soát do VNPAY báo thành công muộn',
                    'revenue.allocated' => 'Phân bổ doanh thu',
                    'payout.created' => 'Tạo lệnh chi trả',
                    'payout.approved' => 'Duyệt chi trả',
                    'payout.reconciliation_requested' => 'Yêu cầu đối soát',
                    'payout.late_success' => 'VNPAY báo thành công sau khi đóng lệnh',
                    'payout.confirmed' => 'Xác nhận chi trả',
                    'payout.cancelled' => 'Hủy lệnh chi trả',
                    default => $event->action,
                } }}</p>
                <p>{{ $event->occurred_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} · {{ $event->actor?->name ?? ($event->actor_id ? 'Tài khoản đã xóa' : 'Hệ thống') }}</p>
                @if ($event->reason)
                    <p class="wrap-anywhere">{{ $event->reason }}</p>
                @endif
                @if ($event->action === 'payment.confirmed_failed')
                    <p class="wrap-anywhere">Mã chứng từ {{ $event->evidence_key }}</p>
                @endif
            </div>
        @empty
            <p>Chưa có thao tác được ghi nhận.</p>
        @endforelse
    </section>
</div>
