<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use App\Notifications\PayoutConfirmationCode;
use Brick\Math\BigInteger;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ManageInstructorPayouts
{
    public function __construct(private readonly InstructorRevenueSummary $summary) {}

    /**
     * @param  array{request_key: string, amount: int|string, channel_account: string, bank_name: string, account_number: string, account_holder: string}  $data
     */
    public function create(User $actor, User $instructor, array $data): Payout
    {
        Gate::forUser($actor)->authorize('create', Payout::class);

        if (! preg_match('/^[1-9][0-9]{0,16}$/D', (string) $data['amount'])) {
            throw new DomainException('Nhập số tiền chi trả hợp lệ theo VND nguyên.');
        }

        $amount = BigInteger::of($data['amount']);
        $environment = $this->summary->environment();
        $key = 'manual-'.$environment.'-'.hash('sha256', $instructor->id.':'.$actor->id.':'.$data['request_key']);
        $destination = [
            'bank_name' => $data['bank_name'],
            'account_number' => $data['account_number'],
            'account_holder' => $data['account_holder'],
        ];

        return DB::transaction(function () use ($actor, $instructor, $data, $amount, $key, $environment, $destination): Payout {
            // Serialize reservations for this instructor before reading the ledger.
            $instructor = User::query()->lockForUpdate()->findOrFail($instructor->getKey());
            $existing = $instructor->payouts()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                if (! $amount->isEqualTo($existing->amount)
                    || $data['channel_account'] !== $existing->channel_account
                    || $destination !== $existing->destination_snapshot) {
                    throw new DomainException('Lệnh này đã được tạo. Mở biểu mẫu mới để lập lệnh khác.');
                }

                return $existing;
            }

            if (! $instructor->canReceivePayouts()) {
                throw new DomainException('Giảng viên đang bị hạn chế chi trả.');
            }

            $available = $this->summary->calculate($instructor)['available'];

            if ($available === null) {
                throw new DomainException('Dữ liệu số dư cần được kiểm tra trước khi chi trả.');
            }

            if ($amount->isGreaterThan($available)) {
                throw new DomainException('Số tiền chi trả vượt số dư khả dụng.');
            }

            $payout = new Payout;
            $payout->forceFill([
                'instructor_id' => $instructor->getKey(),
                'currency' => 'VND',
                'environment' => $environment,
                'payout_number' => 'PAYOUT-'.Str::ulid(),
                'idempotency_key' => $key,
                'amount' => (string) $amount,
                'method' => 'manual_bank_transfer',
                'channel_account' => $data['channel_account'],
                'destination_snapshot' => $destination,
                'status' => 'requested',
                'created_by' => $actor->getKey(),
            ])->save();

            $this->reserveAllocations($payout, $amount);
            $this->record($actor, $payout, 'payout.created');

            return $payout;
        }, attempts: 3);
    }

    public function sendConfirmationCode(User $actor, Payout $payout): void
    {
        $payout = Payout::query()->findOrFail($payout->getKey());
        Gate::forUser($actor)->authorize('confirm', $payout);
        $this->ensureOpen($payout);

        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new DomainException('Chưa cấu hình gửi email xác nhận chi trả.');
        }

        $limit = 'payout-code-send:'.$actor->id;

        if (RateLimiter::tooManyAttempts($limit, 3)) {
            throw new DomainException('Đã gửi quá nhiều mã. Vui lòng thử lại sau.');
        }

        RateLimiter::hit($limit, 60);
        $code = (string) random_int(100000, 999999);
        try {
            $actor->notify(new PayoutConfirmationCode($payout->payout_number, $code));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            throw new DomainException('Gửi email xác nhận thất bại. Vui lòng thử lại.');
        }

        Cache::put($this->codeKey($actor, $payout), Hash::make($code), now()->addMinutes(10));
    }

    public function confirm(User $actor, Payout $payout, string $reference, UploadedFile $evidence, #[SensitiveParameter] string $code): void
    {
        Gate::forUser($actor)->authorize('confirm', $payout);
        $this->ensureOpen($payout);
        $reference = trim($reference);

        $validator = Validator::make(['external_reference' => $reference, 'evidence' => $evidence], [
            'external_reference' => ['required', 'string', 'max:200'],
            'evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if ($validator->fails()) {
            throw new DomainException('Nhập mã giao dịch và chọn ảnh JPG, PNG hoặc WebP tối đa 5 MB.');
        }

        $this->verifyConfirmationCode($actor, $payout, $code);
        $hash = hash_file('sha256', $evidence->getPathname());
        $disk = Storage::disk('local');
        $key = $hash === false ? false : $disk->putFileAs('payout-evidence/'.$payout->getKey(), $evidence, Str::uuid().'.'.$evidence->extension(), 'private');

        if ($key === false) {
            throw new DomainException('Không lưu được bằng chứng chuyển khoản.');
        }

        $confirmed = false;

        try {
            DB::transaction(function () use ($actor, $payout, $reference, $hash, $key): void {
                $payout = Payout::query()->lockForUpdate()->findOrFail($payout->getKey());
                $this->ensureOpen($payout);
                $fromStatus = $payout->status;
                $now = now();

                $payout->forceFill([
                    'status' => 'succeeded',
                    'approved_at' => $payout->approved_at ?? $now,
                    'confirmed_by' => $actor->getKey(),
                    'confirmed_at' => $now,
                    'paid_at' => $now,
                    'external_reference' => $reference,
                    'evidence_key' => $key,
                    'evidence_hash' => $hash,
                ])->save();

                $this->record($actor, $payout, 'payout.confirmed', $fromStatus);
            });

            $confirmed = true;
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'uq_payouts_3')) {
                throw $exception;
            }

            throw new DomainException('Mã giao dịch đã được ghi nhận cho tài khoản chuyển tiền này.');
        } finally {
            if (! $confirmed) {
                $disk->delete($key);
            }
        }

        Cache::forget($this->codeKey($actor, $payout));
    }

    public function cancel(User $actor, Payout $payout, string $reason): void
    {
        Gate::forUser($actor)->authorize('cancel', $payout);
        $reason = trim($reason);

        if ($reason === '') {
            throw new DomainException('Nhập lý do hủy lệnh chi trả.');
        }

        DB::transaction(function () use ($actor, $payout, $reason): void {
            $payout = Payout::query()->lockForUpdate()->findOrFail($payout->getKey());
            $this->ensureOpen($payout);
            $fromStatus = $payout->status;
            $payout->forceFill(['status' => 'cancelled', 'failure_reason' => $reason])->save();

            $this->record($actor, $payout, 'payout.cancelled', $fromStatus);
        });
    }

    private function reserveAllocations(Payout $payout, BigInteger $amount): void
    {
        $allocations = $this->summary->eligibleAllocations()
            ->where('instructor_id', $payout->instructor_id)
            ->withSum(['adjustments as effective_delta' => fn (Builder $query): Builder => $query->where('effective_at', '<=', now())], 'instructor_delta')
            ->withSum(['payoutItems as reserved_amount' => fn (Builder $query): Builder => $query
                ->whereHas('payout', fn (Builder $payouts): Builder => $payouts
                    ->where('environment', $payout->environment)
                    ->whereIn('status', [...Payout::OPEN_STATUSES, 'succeeded']))], 'amount')
            ->orderBy('eligible_at')
            ->orderBy('id')
            ->cursor();

        /** @var RevenueAllocation $allocation */
        foreach ($allocations as $allocation) {
            $remaining = BigInteger::of($allocation->instructor_amount)
                ->plus($allocation->effective_delta ?? 0)
                ->minus($allocation->reserved_amount ?? 0);

            if ($remaining->isPositive()) {
                $reserved = BigInteger::min($remaining, $amount);
                $payout->items()->forceCreate(['allocation_id' => $allocation->id, 'amount' => (string) $reserved]);
                $amount = $amount->minus($reserved);
            }

            if ($amount->isZero()) {
                return;
            }
        }

        throw new DomainException('Không đủ khoản doanh thu khả dụng để phân bổ.');
    }

    private function verifyConfirmationCode(User $actor, Payout $payout, #[SensitiveParameter] string $code): void
    {
        $limit = 'payout-code-verify:'.$actor->id;
        $hash = Cache::get($this->codeKey($actor, $payout));

        if (RateLimiter::tooManyAttempts($limit, 5)) {
            throw new DomainException('Đã thử quá nhiều lần. Vui lòng thử lại sau.');
        }

        if (! is_string($hash) || ! Hash::check($code, $hash)) {
            RateLimiter::hit($limit, 600);

            throw new DomainException('Mã xác nhận sai hoặc đã hết hạn.');
        }
    }

    private function codeKey(User $actor, Payout $payout): string
    {
        return 'payout-code:'.$actor->id.':'.$payout->id.':'.hash('sha256', session()->getId());
    }

    private function ensureOpen(Payout $payout): void
    {
        if (! $payout->isOpen()) {
            throw new DomainException('Lệnh chi trả đã được xử lý.');
        }
    }

    private function record(User $actor, Payout $payout, string $action, ?string $fromStatus = null): void
    {
        $log = new AuditLog;
        $log->forceFill([
            'actor_id' => $actor->getKey(),
            'subject_user_id' => $payout->instructor_id,
            'payout_id' => $payout->getKey(),
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $payout->status,
            'reason' => $payout->failure_reason,
            'idempotency_key' => $action.'-'.$payout->getKey(),
            'occurred_at' => now(),
        ])->save();
    }
}
