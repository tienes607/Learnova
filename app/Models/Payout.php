<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payout extends Model
{
    public const OPEN_STATUSES = ['requested', 'processing', 'unknown'];

    public const STATUS_LABELS = [
        'requested' => 'Chờ chi trả',
        'processing' => 'Đang xử lý',
        'unknown' => 'Đang đối soát',
        'succeeded' => 'Đã chi trả',
        'failed' => 'Thất bại',
        'cancelled' => 'Đã hủy',
    ];

    protected $guarded = ['*'];

    protected $hidden = [
        'destination_snapshot',
        'evidence_key',
        'evidence_hash',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'destination_snapshot' => 'encrypted:array',
        ];
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayoutItem::class, 'payout_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'payout_id', 'id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'succeeded' => 'success',
            'failed', 'cancelled' => 'danger',
            'requested', 'processing', 'unknown' => 'warning',
            default => 'gray',
        };
    }
}
