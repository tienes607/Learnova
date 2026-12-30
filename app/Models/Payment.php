<?php

namespace App\Models;

use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const EXTERNAL_REFUND = 'reversal_resolved_external';

    public const DUPLICATE_EXTERNAL_REFUND = 'duplicate_resolved_external';

    public const EXTERNAL_REFUND_OUTCOMES = [self::EXTERNAL_REFUND, self::DUPLICATE_EXTERNAL_REFUND];

    public const VNPAY_RETRY_HOURS = 24;

    protected $guarded = ['*'];

    protected $hidden = ['pay_url'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'verified_at' => 'immutable_datetime',
            'succeeded_at' => 'immutable_datetime',
            'provider_paid_at' => 'immutable_datetime',
            'next_reconcile_at' => 'immutable_datetime',
            'last_vnpay_check_at' => 'immutable_datetime',
            'reconciled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<Payment> $query */
    public function scopeAwaitingVnpayResult(Builder $query): Builder
    {
        return $query->where('payments.provider', 'vnpay')
            ->whereIn('payments.status', ['pending', 'processing', 'unknown'])
            ->whereNotNull('payments.pay_url')
            ->where('payments.reconciliation_status', '!=', 'resolved');
    }

    /** @param Builder<Payment> $query */
    public function scopeOverdueVnpay(Builder $query): Builder
    {
        return $query->awaitingVnpayResult()
            ->where('payments.reconciliation_status', 'none')
            ->where('payments.created_at', '<', now()->subHours(self::VNPAY_RETRY_HOURS));
    }

    /** @param Builder<Payment> $query */
    public function scopeBlockingRetry(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query->whereNull('reconciliation_outcome')
            ->orWhereNotIn('reconciliation_outcome', self::EXTERNAL_REFUND_OUTCOMES))
            ->where(fn (Builder $query): Builder => $query->where('status', '!=', 'failed')
                ->orWhereNull('verified_at')
                ->orWhereNot(fn (Builder $query): Builder => $query->whereNotNull('verification_source')->withGatewayEvidence())
                ->orWhere('reconciliation_status', 'required'));
    }

    public function scopeWithGatewayEvidence(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query->where('verification_source', 'ipn')
            ->orWhere(fn (Builder $query): Builder => $query->where('verification_source', 'reconciliation')
                ->where('reconciliation_status', 'resolved')->where('reconciliation_outcome', 'confirmed_failed')->where('payments.status', 'failed'))
            ->orWhere(fn (Builder $query): Builder => $query->where('verification_source', 'query')->has('verifiedQueryNotifications')));
    }

    public function scopeForReconciliationDisplay(Builder $query): Builder
    {
        return $query->where('status', 'succeeded')->withGatewayEvidence()
            ->where(fn (Builder $query): Builder => $query->where('reconciliation_status', 'required')
                ->orWhereIn('reconciliation_outcome', self::EXTERNAL_REFUND_OUTCOMES))
            ->orderByRaw("CASE WHEN reconciliation_status = 'required' THEN 0 ELSE 1 END")
            ->latest('id');
    }

    public function hasVerifiedGatewayResult(): bool
    {
        return $this->verified_at !== null && match ($this->verification_source) {
            'ipn' => true,
            'reconciliation' => $this->status === 'failed' && $this->reconciliation_status === 'resolved'
                && $this->reconciliation_outcome === 'confirmed_failed',
            'query' => $this->verified_query_notifications_exists ?? $this->verifiedQueryNotifications()->exists(),
            default => false,
        };
    }

    public function failureAdvice(): ?string
    {
        if ($this->status !== 'failed' || ! $this->hasVerifiedGatewayResult() || $this->reconciliation_status === 'required') {
            return null;
        }

        return match ($this->verification_source === 'ipn' ? $this->result_code : null) {
            '09' => 'Thẻ chưa bật thanh toán trực tuyến. Hãy liên hệ ngân hàng hoặc chọn thẻ khác.',
            '11' => 'Phiên thanh toán đã hết thời gian chờ. Hãy kiểm tra hạn đơn trước khi thử lại.',
            '24' => 'Bạn đã hủy giao dịch tại VNPAY. Bạn có thể thử lại nếu vẫn muốn mua.',
            '51' => 'Số dư chưa đủ. Hãy kiểm tra tài khoản hoặc chọn thẻ khác.',
            '65' => 'Giao dịch vượt hạn mức trong ngày. Hãy kiểm tra hạn mức với ngân hàng.',
            '75' => 'Ngân hàng đang bảo trì. Hãy thử lại sau hoặc chọn ngân hàng khác.',
            default => 'Hãy kiểm tra thông tin thanh toán. Nếu tài khoản đã bị trừ tiền, hãy liên hệ hỗ trợ kèm mã đơn trước khi thử lại.',
        };
    }

    public function requiresLateReconciliation(Order $order): bool
    {
        return $order->status === 'expired' && $order->settled_payment_id === null
            && $this->requiresVerifiedReconciliation($order);
    }

    public function requiresExternalRefundReconciliation(Order $order): bool
    {
        return $this->requiresVerifiedReconciliation($order) && match ($order->status) {
            'expired', 'cancelled' => $order->settled_payment_id === null,
            'paid' => $order->settled_payment_id !== null && $order->settled_payment_id !== $this->id,
            default => false,
        };
    }

    private function requiresVerifiedReconciliation(Order $order): bool
    {
        return $order->id === $this->order_id
            && $this->provider === 'vnpay' && $this->environment === self::revenueEnvironment()
            && $this->status === 'succeeded' && $this->hasVerifiedGatewayResult()
            && $this->reconciliation_status === 'required'
            && $this->amount === $order->amount && $this->currency === $order->currency;
    }

    public static function revenueEnvironment(): string
    {
        return self::usesSandbox() ? 'sandbox' : 'production';
    }

    public static function usesSandbox(): bool
    {
        return ! app()->isProduction() || config('services.vnpay.allow_sandbox_in_production') === true;
    }

    /** @param Builder<Payment> $query */
    public function scopeVerifiedSettlement(Builder $query, ?string $environment = null): Builder
    {
        return $query->where('payments.provider', 'vnpay')
            ->where('payments.environment', $environment ?? self::revenueEnvironment())
            ->where('payments.status', 'succeeded')
            ->whereNotNull('payments.verified_at')
            ->whereHas('settledOrder', fn (Builder $orders): Builder => $orders
                ->whereColumn('orders.amount', 'payments.amount'));
    }

    public function scopeExternalRefunds(Builder $query): Builder
    {
        return $query->where('payments.provider', 'vnpay')
            ->where('payments.environment', self::revenueEnvironment())
            ->where('payments.status', 'succeeded')
            ->withGatewayEvidence()
            ->whereNotNull('payments.verified_at')
            ->where('payments.reconciliation_status', 'resolved')
            ->whereIn('payments.reconciliation_outcome', self::EXTERNAL_REFUND_OUTCOMES);
    }

    public function wasRefundedExternally(): bool
    {
        return in_array($this->reconciliation_outcome, self::EXTERNAL_REFUND_OUTCOMES, true);
    }

    public function settledOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'settled_payment_id', 'id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id')->withTrashed();
    }

    public function isOverdueForReview(): bool
    {
        return $this->provider === 'vnpay' && $this->environment === self::revenueEnvironment()
            && $this->reconciliation_status === 'none' && $this->pay_url !== null
            && $this->created_at->lt(now()->subHours(self::VNPAY_RETRY_HOURS))
            && in_array($this->status, ['pending', 'processing', 'unknown'], true);
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by', 'id')->withTrashed();
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PaymentNotification::class, 'payment_id', 'id');
    }

    public function verifiedQueryNotifications(): HasMany
    {
        return $this->notifications()->where('source', 'query')->where('verification_status', 'valid')->where('processing_status', 'applied');
    }

    public function grant(): HasOne
    {
        return $this->hasOne(EnrollmentGrant::class, 'payment_id', 'id');
    }

    public function allocation(): HasOne
    {
        return $this->hasOne(RevenueAllocation::class, 'payment_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'payment_id', 'id');
    }
}
