<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueAllocation extends Model
{
    use HasFactory;

    protected $table = 'revenue_allocations';

    protected $fillable = [
        'payment_id',
        'order_id',
        'instructor_id',
        'policy_id',
        'gross_amount',
        'instructor_amount',
        'platform_amount',
        'gateway_fee_amount',
        'net_instructor_amount',
        'currency',
        'status',
        'payout_id',
        'allocated_at',
        'payout_eligible_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'instructor_amount' => 'decimal:2',
            'platform_amount' => 'decimal:2',
            'gateway_fee_amount' => 'decimal:2',
            'net_instructor_amount' => 'decimal:2',
            'allocated_at' => 'datetime',
            'payout_eligible_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /**
     * @return BelongsTo<RevenuePolicy, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(RevenuePolicy::class);
    }
}
