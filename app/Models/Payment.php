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
            'reconciled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<Payment> $query */
    public function scopeBlockingRetry(Builder $query): Builder
    {
        return $query->where('status', '!=', 'failed')
            ->orWhereNull('verified_at')
            ->orWhere('reconciliation_status', 'required');
    }

    public static function revenueEnvironment(): string
    {
        return app()->isProduction() ? 'production' : 'sandbox';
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

    public function settledOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'settled_payment_id', 'id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by', 'id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PaymentNotification::class, 'payment_id', 'id');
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
