<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'provider',
        'environment',
        'merchant_account',
        'request_id',
        'provider_order_id',
        'provider_transaction_id',
        'amount',
        'currency',
        'status',
        'result_code',
        'verified_at',
        'succeeded_at',
        'provider_paid_at',
        'verification_source',
        'reconciliation_status',
        'next_reconcile_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'verified_at' => 'datetime',
            'succeeded_at' => 'datetime',
            'provider_paid_at' => 'datetime',
            'next_reconcile_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
