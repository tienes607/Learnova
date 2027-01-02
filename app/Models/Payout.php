<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payout extends Model
{
    public const MANUAL_BANK_TRANSFER = 'manual_bank_transfer';

    public const DEMO_WALLET = 'demo_wallet';

    public const VNPAY_SANDBOX = 'vnpay_sandbox';

    public const METHOD_LABELS = [
        self::MANUAL_BANK_TRANSFER => 'Chuyển khoản thủ công',
        self::DEMO_WALLET => 'Chuyển ví demo Learnova',
        self::VNPAY_SANDBOX => 'Thẻ thử nghiệm VNPAY',
    ];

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
        'vnpay_checkout_url',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
            'last_vnpay_check_at' => 'immutable_datetime',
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

    public function handlerId(): int
    {
        return $this->assigned_admin_id ?? $this->created_by;
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id')->withTrashed();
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

    public function notifications(): HasMany
    {
        return $this->hasMany(PaymentNotification::class, 'payout_id', 'id');
    }

    /** @return array<int|string, string> */
    public static function sourceAccountOptions(string $environment): array
    {
        $configured = explode(',', (string) config("services.payouts.source_accounts.{$environment}"));
        $previouslyUsed = static::query()
            ->where('environment', $environment)
            ->where('method', self::MANUAL_BANK_TRANSFER)
            ->where('status', 'succeeded')
            ->distinct()->orderBy('channel_account')->pluck('channel_account');

        return collect($configured)
            ->map(fn (string $account): string => trim($account))
            ->concat($previouslyUsed)
            ->filter(fn (string $account): bool => $account !== '' && mb_strlen($account) <= 100)
            ->mapWithKeys(fn (string $account): array => [$account => $account])
            ->all();
    }

    /** @param Builder<Payout> $query */
    public function scopeAwaitingAdminAction(Builder $query): Builder
    {
        return $query->where(fn (Builder $open): Builder => $open
            ->whereIn('payouts.status', ['requested', 'unknown'])
            ->orWhere(fn (Builder $bank): Builder => $bank
                ->where('payouts.status', 'processing')
                ->where('payouts.method', self::MANUAL_BANK_TRANSFER))
            ->orWhere(fn (Builder $vnpay): Builder => $vnpay
                ->where('payouts.status', 'processing')
                ->where('payouts.method', self::VNPAY_SANDBOX)
                ->where('payouts.approved_at', '<', now()->subHours(Payment::VNPAY_RETRY_HOURS))));
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function paysDemoWallet(): bool
    {
        return in_array($this->method, [self::DEMO_WALLET, self::VNPAY_SANDBOX], true);
    }

    public function vnpayReference(): string
    {
        return str_replace('-', '', $this->payout_number);
    }

    public function canCancel(): bool
    {
        return $this->paysDemoWallet() && $this->isOpen() && ($this->method !== self::VNPAY_SANDBOX || $this->approved_at === null
            || ($this->external_reference === null && $this->approved_at->addHour()->isPast()));
    }

    public function canStartBankTransfer(): bool
    {
        return $this->method === self::MANUAL_BANK_TRANSFER && $this->status === 'requested'
            && $this->approved_at === null && ! $this->hasTransferRecord();
    }

    public function canRequestBankReconciliation(): bool
    {
        return $this->method === self::MANUAL_BANK_TRANSFER && in_array($this->status, ['requested', 'processing'], true);
    }

    public function canConfirmWithCode(): bool
    {
        return match ($this->method) {
            self::MANUAL_BANK_TRANSFER => in_array($this->status, ['processing', 'unknown'], true),
            self::DEMO_WALLET => $this->isOpen(),
            default => false,
        };
    }

    public function canReportUnpaid(): bool
    {
        return $this->method === self::MANUAL_BANK_TRANSFER && $this->status === 'unknown' && ! $this->hasTransferRecord();
    }

    private function hasTransferRecord(): bool
    {
        return $this->external_reference !== null || $this->evidence_key !== null || $this->evidence_hash !== null
            || $this->confirmed_at !== null || $this->paid_at !== null;
    }

    public function hasRegisteredDestination(): bool
    {
        $snapshot = $this->destination_snapshot;
        if ($this->paysDemoWallet()) {
            return isset($snapshot['wallet_code']) && $snapshot['wallet_code'] === $this->instructor?->demoWallet?->code;
        }

        if (isset($snapshot['registration_id'])) {
            return true;
        }

        $registered = $this->instructor?->payout_account;

        return $registered !== null
            && ($snapshot['bank_name'] ?? null) === $registered['bank_name']
            && ($snapshot['account_number'] ?? null) === $registered['account_number']
            && ($snapshot['account_holder'] ?? null) === $registered['account_holder'];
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
