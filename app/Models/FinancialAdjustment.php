<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\JoinClause;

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

    /** @return Builder<FinancialAdjustment> */
    public static function totalsByAllocation(CarbonInterface $until): Builder
    {
        $cutoff = $until->format('Y-m-d H:i:s.u');

        return static::query()
            ->leftJoin('financial_adjustments as reversal', fn (JoinClause $join): JoinClause => $join
                ->on('reversal.reverses_id', '=', 'financial_adjustments.id')
                ->where('reversal.effective_at', '<=', $cutoff))
            ->where('financial_adjustments.effective_at', '<=', $cutoff)
            ->select('financial_adjustments.allocation_id')
            ->selectRaw('SUM(financial_adjustments.instructor_delta) AS instructor_delta, SUM(financial_adjustments.platform_delta) AS platform_delta')
            ->selectRaw('SUM(financial_adjustments.gateway_fee_delta) AS fee_delta')
            ->selectRaw("MAX(financial_adjustments.kind = 'gateway_fee_confirmation' AND reversal.id IS NULL) AS fee_confirmed")
            ->groupBy('financial_adjustments.allocation_id');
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
