<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenuePolicy extends Model
{
    public const UPDATED_AT = null;

    public const PLATFORM_FEE = 'platform_absorbs_gateway_fee';

    public const SHARED_FEE = 'deduct_before_split';

    public const FEE_RULES = [
        self::PLATFORM_FEE => 'Nền tảng chịu toàn bộ phí',
        self::SHARED_FEE => 'Trừ phí trước khi chia',
    ];

    public const PERCENT_PATTERN = '/^\d+(?:\.\d{1,4})?$/D';

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'effective_from' => 'immutable_datetime',
            'effective_to' => 'immutable_datetime',
            'instructor_rate' => 'decimal:6',
            'gateway_fee_rate' => 'decimal:6',
            'waiting_period_days' => 'integer',
            'approved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<RevenuePolicy> $query */
    public function scopeEffectiveAt(Builder $query, CarbonInterface $at): Builder
    {
        $timestamp = $at->format($this->getDateFormat());

        return $query->where('effective_from', '<=', $timestamp)
            ->where(fn (Builder $period): Builder => $period->whereNull('effective_to')->orWhere('effective_to', '>', $timestamp))
            ->latest('effective_from')->latest('version');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RevenueAllocation::class, 'policy_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'policy_id', 'id');
    }
}
