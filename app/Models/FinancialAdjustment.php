<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FinancialAdjustment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = [
        'evidence_key',
        'evidence_hash',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'instructor_delta' => 'decimal:2',
            'platform_delta' => 'decimal:2',
            'basis_delta' => 'decimal:2',
            'gateway_fee_delta' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
            'effective_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<FinancialAdjustment> $query */
    public function scopeRevenueAdjustments(Builder $query): Builder
    {
        return $query->whereIn('financial_adjustments.kind', ['manual', 'reversal'])
            ->whereHas('allocation.payment', fn (Builder $payments): Builder => $payments->verifiedSettlement());
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(RevenueAllocation::class, 'allocation_id', 'id');
    }

    public function reversedAdjustment(): BelongsTo
    {
        return $this->belongsTo(FinancialAdjustment::class, 'reverses_id', 'id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(FinancialAdjustment::class, 'reverses_id', 'id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'adjustment_id', 'id');
    }
}
