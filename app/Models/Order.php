<?php

namespace App\Models;

use App\Notifications\DecisionNotification;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'list_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'expires_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function notifyBuyer(string $title, string $message): void
    {
        if ($this->buyer !== null) {
            $prefix = Payment::usesSandbox() ? '[Thử nghiệm] ' : '';
            (new DecisionNotification($prefix.$title, "Đơn {$this->order_number} · {$this->course_title}. ".$message))->deliver($this->buyer);
        }
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function purchasedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'purchased_revision_id', 'id');
    }

    public function settledPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'settled_payment_id', 'id')->withExists('verifiedQueryNotifications');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id', 'id');
    }

    private function isPastPaymentDeadline(CarbonInterface $at): bool
    {
        return $this->status === 'pending' && $this->expires_at <= $at;
    }

    public function effectiveStatus(): string
    {
        return $this->isPastPaymentDeadline(now()) ? 'expired' : $this->status;
    }

    public function scopeWithEffectiveStatus(Builder $query, string $status): Builder
    {
        $at = now()->format($this->getDateFormat());

        return match ($status) {
            'pending' => $query->where('status', 'pending')->where('expires_at', '>', $at),
            'expired' => $query->where(fn (Builder $orders): Builder => $orders->where('status', 'expired')
                ->orWhere(fn (Builder $pending): Builder => $pending->where('status', 'pending')->where('expires_at', '<=', $at))),
            default => $query->where('status', $status),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->effectiveStatus()) {
            'paid' => 'Đã thanh toán',
            'expired' => 'Đã hết hạn',
            'cancelled' => 'Đã hủy',
            default => 'Chờ thanh toán',
        };
    }

    public function paymentStatusLabel(): string
    {
        if ($this->status === 'paid') {
            return 'Thanh toán thành công.';
        }

        $payment = $this->reconciliationPayment ?? $this->latestPayment;

        return match (true) {
            $payment?->wasRefundedExternally() => 'Giao dịch đã được hoàn tiền bên ngoài hệ thống.',
            $payment?->status === 'succeeded' && $payment->hasVerifiedGatewayResult() && $payment->reconciliation_status === 'required' => 'Cổng thanh toán đã xác nhận giao dịch. Đơn hàng đang được đối soát.',
            $payment?->status === 'failed' && $payment->hasVerifiedGatewayResult() && $payment->reconciliation_status !== 'required' => 'Thanh toán thất bại.',
            $payment !== null => 'Đang xử lý thanh toán.',
            default => 'Chưa thanh toán.',
        };
    }

    public function expireIfDue(CarbonInterface $at): void
    {
        if (! $this->isPastPaymentDeadline($at)) {
            return;
        }

        $timestamp = $at->format($this->getDateFormat());

        self::query()->whereKey($this->getKey())
            ->where('status', 'pending')
            ->where('expires_at', '<=', $timestamp)
            ->update(['status' => 'expired', 'expired_at' => $timestamp]);

        $this->refresh();
    }

    /** @return HasOne<Payment, $this> */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id', 'id')
            ->ofMany(['created_at' => 'max', 'id' => 'max'])->withExists('verifiedQueryNotifications');
    }

    /** An earlier attempt can be confirmed after the learner has already retried. */
    public function reconciliationPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id', 'id')
            ->forReconciliationDisplay()->withExists('verifiedQueryNotifications');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'order_id', 'id');
    }
}
