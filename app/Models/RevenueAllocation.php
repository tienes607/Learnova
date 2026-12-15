<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenueAllocation extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'basis_amount' => 'decimal:2',
            'gateway_fee_amount' => 'decimal:2',
            'fee_before_split' => 'decimal:2',
            'disputed_at' => 'immutable_datetime',
            'instructor_rate' => 'decimal:6',
            'instructor_amount' => 'decimal:2',
            'platform_amount' => 'decimal:2',
            'rounding_delta' => 'decimal:6',
            'recognized_at' => 'immutable_datetime',
            'eligible_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(RevenuePolicy::class, 'policy_id', 'id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(FinancialAdjustment::class, 'allocation_id', 'id');
    }

    public function payoutItems(): HasMany
    {
        return $this->hasMany(PayoutItem::class, 'allocation_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'allocation_id', 'id');
    }
}
