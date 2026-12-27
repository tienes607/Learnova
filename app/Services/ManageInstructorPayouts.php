<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DemoWallet;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use App\Notifications\DecisionNotification;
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
    public function __construct(
        private readonly InstructorRevenueSummary $summary,
        private readonly VnpayGateway $gateway,
        private readonly InstructorPayoutAccount $accounts,
    ) {}

    /**
     * @param  array{request_key: string, amount: int|string, channel_account: string, registration_id?: ?string}  $data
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

        return DB::transaction(function () use ($actor, $instructor, $data, $amount, $key, $environment): Payout {
            // Serialize reservations for this instructor before reading the ledger.
            $instructor = User::query()->lockForUpdate()->findOrFail($instructor->getKey());
            $existing = $instructor->payouts()->where('idempotency_key', $key)->first();
            $method = match ($data['channel_account']) {
                DemoWallet::PLATFORM => Payout::DEMO_WALLET,
                Payout::VNPAY_SANDBOX => Payout::VNPAY_SANDBOX,
                default => Payout::MANUAL_BANK_TRANSFER,
            };
            $useWallet = $method !== Payout::MANUAL_BANK_TRANSFER;
            $channel = $method === Payout::VNPAY_SANDBOX ? $this->gateway->merchantAccount() : $data['channel_account'];

            if ($existing !== null) {
                if (! $amount->isEqualTo($existing->amount)
                    || $method !== $existing->method || $channel !== $existing->channel_account
                    || (! $useWallet && ($data['registration_id'] ?? null) !== ($existing->destination_snapshot['registration_id'] ?? null))) {
                    throw new DomainException('Lệnh này đã được tạo. Mở biểu mẫu mới để lập lệnh khác.');
                }

                return $existing;
            }

            if ($useWallet && $environment !== 'sandbox') {
                throw new DomainException('Ví demo chỉ dùng trong môi trường thử nghiệm.');
            }

            if (! $useWallet && ! in_array($data['channel_account'], Payout::sourceAccountOptions($environment), true)) {
                throw new DomainException('Vui lòng chọn tài khoản chuyển tiền trong danh sách.');
            }

            if ($method === Payout::VNPAY_SANDBOX) {
                $configurationError = $this->gateway->checkoutConfigurationError();
                if ($configurationError !== null) {
                    throw new DomainException($configurationError);
                }
                if (! VnpayGateway::supportsAmount((string) $amount)) {
                    throw new DomainException('Số tiền thử nghiệm qua VNPAY phải từ 5.000 đến 1.000.000.000 VND.');
                }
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

            $destination = $useWallet
                ? ['wallet_code' => $this->recipientWallet($instructor, $method)->code]
                : $instructor->payout_account;
            if ($destination === null) {
                throw new DomainException('Giảng viên chưa lưu tài khoản nhận tiền.');
            }

            if (! $useWallet && ($data['registration_id'] ?? null) !== $destination['registration_id']) {
                throw new DomainException('Tài khoản nhận đã thay đổi. Mở lại biểu mẫu để kiểm tra trước khi tạo lệnh.');
            }

            $payout = new Payout;
            $payout->forceFill([
                'instructor_id' => $instructor->getKey(),
                'currency' => 'VND',
                'environment' => $environment,
                'payout_number' => 'PAYOUT-'.Str::ulid(),
                'idempotency_key' => $key,
                'amount' => (string) $amount,
                'method' => $method,
                'channel_account' => $channel,
                'destination_snapshot' => $destination,
                'status' => 'requested',
                'created_by' => $actor->getKey(),
            ])->save();

            $this->reserveAllocations($payout, $amount);
            $this->record($actor, $payout, 'payout.created');

            return $payout;
        }, attempts: 3);
    }

    private function recipientWallet(User $instructor, string $method): DemoWallet
    {
        if ($instructor->demoWallet !== null) {
            return $instructor->demoWallet;
        }

        if ($method === Payout::VNPAY_SANDBOX && $instructor->payout_account !== null) {
            return $this->accounts->activateDemoWallet($instructor);
        }

        throw new DomainException('Giảng viên chưa kích hoạt ví demo.');
    }

    public function takeOver(User $actor, Payout $record, string $reason): void
    {
        $reason = Str::trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new DomainException('Nhập lý do tiếp nhận từ 1 đến 1.000 ký tự.');
        }

        DB::transaction(function () use ($actor, $record, $reason): void {
            $payout = Payout::query()->lockForUpdate()->findOrFail($record->id);
            $admin = User::query()->sharedLock()->findOrFail($actor->id);
            $previous = $payout->handlerId();
            $handler = User::withTrashed()->sharedLock()->findOrFail($previous);
            $payout->setRelation($payout->assigned_admin_id ? 'assignedAdmin' : 'creator', $handler);
            Gate::forUser($admin)->authorize('takeOver', $payout);
            $payout->forceFill(['assigned_admin_id' => $admin->id])->saveOrFail();
            $payout->auditLogs()->forceCreate([
                'actor_id' => $admin->id, 'action' => 'payout.reassigned', 'reason' => $reason,
                'before_data' => ['handler_id' => $previous], 'after_data' => ['handler_id' => $admin->id],
                'idempotency_key' => 'handover-'.Str::uuid(), 'occurred_at' => now(),
            ]);
        }, attempts: 3);
    }

    private function lockForConfirmation(User $actor, Payout $record): Payout
    {
        $payout = Payout::query()->lockForUpdate()->findOrFail($record->getKey());
        $admin = User::withTrashed()->sharedLock()->findOrFail($actor->id);
        Gate::forUser($admin)->authorize('confirm', $payout);

        return $payout;
    }

    public function startBankTransfer(User $actor, Payout $payout): void
    {
        DB::transaction(function () use ($actor, $payout): void {
            $payout = $this->lockForConfirmation($actor, $payout);
            if (! $payout->canStartBankTransfer()) {
                throw new DomainException('Không thể bắt đầu chuyển khoản. Hãy kiểm tra lại lệnh và sao kê ngân hàng.');
            }

            $this->ensurePayoutIsPayable($payout);
            $payout->forceFill(['status' => 'processing', 'approved_at' => now()])->save();
            $this->record($actor, $payout, 'payout.approved', 'requested');
        }, attempts: 3);
    }

    public function requestBankReconciliation(User $actor, Payout $payout): void
    {
        DB::transaction(function () use ($actor, $payout): void {
            $payout = $this->lockForConfirmation($actor, $payout);
            if (! $payout->canRequestBankReconciliation()) {
                throw new DomainException('Không thể chuyển lệnh này sang đối soát.');
            }

            $fromStatus = $payout->status;
            $payout->forceFill(['status' => 'unknown', 'approved_at' => $payout->approved_at ?? now()])->save();
            $this->record($actor, $payout, 'payout.reconciliation_requested', $fromStatus);
        });
    }

    public function sendConfirmationCode(User $actor, Payout $payout, bool $forCancellation = false): void
    {
        $payout = Payout::query()->findOrFail($payout->getKey());
        $actor = User::withTrashed()->findOrFail($actor->id);
        Gate::forUser($actor)->authorize('confirm', $payout);
        $this->ensureOpen($payout);
        if ($forCancellation) {
            $this->ensureCanReportUnpaid($payout);
        } else {
            $this->ensureRegisteredDestination($payout);
            $this->ensureCanConfirmWithCode($payout);
        }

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
            $actor->notify(new PayoutConfirmationCode($payout->payout_number, $code, $forCancellation));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            throw new DomainException('Gửi email xác nhận thất bại. Vui lòng thử lại.');
        }

        Cache::put($this->codeKey($actor, $payout, $forCancellation), Hash::make($code), now()->addMinutes(10));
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
                $payout = $this->lockForConfirmation($actor, $payout);
                $this->ensureOpen($payout);
                if ($payout->method !== Payout::MANUAL_BANK_TRANSFER) {
                    throw new DomainException('Lệnh ví demo cần được xác nhận bằng thao tác chuyển ví.');
                }
                $this->ensureCanConfirmWithCode($payout);
                $this->ensurePayoutIsPayable($payout);
                $payout->forceFill([
                    'evidence_key' => $key,
                    'evidence_hash' => $hash,
                ]);
                $this->complete($actor, $payout, $reference);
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

    public function confirmDemoWallet(User $actor, Payout $payout, #[SensitiveParameter] string $code): void
    {
        Gate::forUser($actor)->authorize('confirm', $payout);
        $this->verifyConfirmationCode($actor, $payout, $code);

        DB::transaction(function () use ($actor, $payout): void {
            // Lock the common source before reading its balance so different instructors cannot spend it concurrently.
            $source = DemoWallet::query()->lockForUpdate()->findOrFail(DemoWallet::PLATFORM);
            $payout = $this->lockForConfirmation($actor, $payout);
            $this->ensureOpen($payout);
            if ($payout->method !== Payout::DEMO_WALLET || $payout->environment !== 'sandbox' || $this->summary->environment() !== 'sandbox') {
                throw new DomainException('Lệnh này không dùng ví demo.');
            }

            $this->ensurePayoutIsPayable($payout);
            if (BigInteger::of($payout->amount)->isGreaterThan($source->balance())) {
                throw new DomainException('Ví demo Learnova không đủ số dư để chuyển.');
            }

            $this->complete($actor, $payout, 'DEMO-'.$payout->payout_number);
        }, attempts: 3);

        Cache::forget($this->codeKey($actor, $payout));
    }

    public function startVnpay(User $actor, Payout $payout, string $ipAddress): string
    {
        Gate::forUser($actor)->authorize('confirm', $payout);

        return DB::transaction(function () use ($actor, $payout, $ipAddress): string {
            $payout = $this->lockForConfirmation($actor, $payout);
            if ($payout->environment !== 'sandbox' || $payout->method !== Payout::VNPAY_SANDBOX
                || ! $this->gateway->canCreatePayment() || $this->gateway->merchantAccount() !== $payout->channel_account) {
                throw new DomainException('Lệnh này chưa thể thanh toán qua VNPAY Sandbox.');
            }
            if (! in_array($payout->status, ['requested', 'processing'], true)) {
                throw new DomainException('Kiểm tra kết quả của lệnh trước khi tiếp tục.');
            }
            $this->ensurePayoutIsPayable($payout);
            if ($payout->approved_at !== null) {
                if ($payout->approved_at->addHour()->isPast() || ! $this->gateway->isHostedPaymentUrl((string) $payout->vnpay_checkout_url)) {
                    throw new DomainException('Phiên thanh toán đã đóng. Hãy đối chiếu giao dịch trên VNPAY.');
                }

                return $payout->vnpay_checkout_url;
            }

            $payout->approved_at = now();
            $payout->vnpay_checkout_url = $this->gateway->createPayoutPayment($payout, $ipAddress);
            $payout->status = 'processing';
            $payout->save();
            $this->record($actor, $payout, 'payout.approved', 'requested');

            return $payout->vnpay_checkout_url;
        }, attempts: 3);
    }

    /** Called inside the verified IPN transaction, with the payout locked. */
    public function settleVnpay(Payout $payout, string $transactionId): void
    {
        $this->ensurePayoutIsPayable($payout);
        $payout->failure_reason = null;
        $this->complete(User::withTrashed()->findOrFail($payout->handlerId()), $payout, $transactionId);
    }

    private function ensurePayoutIsPayable(Payout $payout): void
    {
        $instructor = $payout->instructor()->lockForUpdate()->firstOrFail();
        if ($instructor->trashed() || ! $instructor->canReceivePayouts()) {
            throw new DomainException('Giảng viên đang bị hạn chế chi trả.');
        }
        $payout->setRelation('instructor', $instructor);
        $this->ensureRegisteredDestination($payout);
        if (! $this->summary->calculate($instructor)['reservations_covered']) {
            throw new DomainException('Số dư còn lại không đủ điều kiện chi trả các lệnh đang giữ.');
        }
        $this->ensureReservationIsPayable($payout);
    }

    private function complete(User $actor, Payout $payout, string $reference): void
    {
        $fromStatus = $payout->status;
        $now = now();
        $payout->forceFill([
            'status' => 'succeeded',
            'approved_at' => $payout->approved_at ?? $now,
            'confirmed_by' => $actor->getKey(),
            'confirmed_at' => $now,
            'paid_at' => $now,
            'external_reference' => $reference,
        ])->save();

        $this->record($actor, $payout, 'payout.confirmed', $fromStatus);
        $prefix = $payout->environment === 'sandbox' ? '[Thử nghiệm] ' : '';
        (new DecisionNotification(
            $prefix.'Đã hoàn tất chi trả',
            $prefix.'Lệnh '.$payout->payout_number.' đã hoàn tất. Số tiền '.$this->summary->formatAmount($payout->amount).'.',
        ))->deliver($payout->instructor);
    }

    public function cancel(User $actor, Payout $payout, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new DomainException('Nhập lý do hủy lệnh chi trả.');
        }

        DB::transaction(function () use ($actor, $payout, $reason): void {
            $payout = Payout::query()->lockForUpdate()->findOrFail($payout->getKey());
            Gate::forUser($actor)->authorize('cancel', $payout);
            $this->ensureOpen($payout);
            if (! $payout->canCancel()) {
                throw new DomainException('Lệnh đang chờ xác nhận từ VNPAY.');
            }
            $fromStatus = $payout->status;
            $payout->forceFill(['status' => 'cancelled', 'failure_reason' => $reason])->save();

            $this->record($actor, $payout, 'payout.cancelled', $fromStatus);
        });
    }

    public function cancelAfterBankReview(User $actor, Payout $payout, string $reason, bool $verifiedUnpaid, #[SensitiveParameter] string $code): void
    {
        Gate::forUser($actor)->authorize('confirm', $payout);
        $reason = trim($reason);
        if (! $verifiedUnpaid || $reason === '' || mb_strlen($reason) > 1000) {
            throw new DomainException('Hãy xác nhận chưa chi tiền và ghi rõ căn cứ đối soát trong tối đa 1.000 ký tự.');
        }
        $this->verifyConfirmationCode($actor, $payout, $code, forCancellation: true);

        DB::transaction(function () use ($actor, $payout, $reason): void {
            $payout = $this->lockForConfirmation($actor, $payout);
            $this->ensureCanReportUnpaid($payout);
            $payout->forceFill(['status' => 'cancelled', 'failure_reason' => $reason])->save();
            $this->record($actor, $payout, 'payout.cancelled', 'unknown');
        });

        Cache::forget($this->codeKey($actor, $payout, forCancellation: true));
    }

    private function allocationsWithReservations(Payout $payout): Builder
    {
        return $this->summary->eligibleAllocations()
            ->where('instructor_id', $payout->instructor_id)
            ->withSum(['adjustments as effective_delta' => fn (Builder $query): Builder => $query->where('effective_at', '<=', now()->format('Y-m-d H:i:s.u'))], 'instructor_delta')
            ->withSum(['payoutItems as reserved_amount' => fn (Builder $query): Builder => $query
                ->whereHas('payout', fn (Builder $payouts): Builder => $payouts
                    ->where('environment', $payout->environment)
                    ->whereIn('status', [...Payout::OPEN_STATUSES, 'succeeded']))], 'amount')
            ->orderBy('eligible_at')
            ->orderBy('id');
    }

    private function unreservedAmount(RevenueAllocation $allocation): BigInteger
    {
        return BigInteger::of($allocation->instructor_amount)
            ->plus($allocation->effective_delta ?? 0)
            ->minus($allocation->reserved_amount ?? 0);
    }

    private function ensureReservationIsPayable(Payout $payout): void
    {
        $items = $payout->items()->pluck('amount', 'allocation_id');
        $covered = BigInteger::zero();

        foreach ($this->allocationsWithReservations($payout)->whereKey($items->keys())->cursor() as $allocation) {
            if (! $this->unreservedAmount($allocation)->isNegative()) {
                $covered = $covered->plus($items[$allocation->id]);
            }
        }

        if (! $covered->isEqualTo($payout->amount)) {
            throw new DomainException('Khoản doanh thu đang giữ không còn đủ điều kiện chi trả.');
        }
    }

    private function reserveAllocations(Payout $payout, BigInteger $amount): void
    {
        foreach ($this->allocationsWithReservations($payout)->cursor() as $allocation) {
            $remaining = $this->unreservedAmount($allocation);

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

    private function verifyConfirmationCode(User $actor, Payout $payout, #[SensitiveParameter] string $code, bool $forCancellation = false): void
    {
        $limit = 'payout-code-verify:'.$actor->id;
        $hash = Cache::get($this->codeKey($actor, $payout, $forCancellation));

        if (RateLimiter::tooManyAttempts($limit, 5)) {
            throw new DomainException('Đã thử quá nhiều lần. Vui lòng thử lại sau.');
        }

        if (! is_string($hash) || ! Hash::check($code, $hash)) {
            RateLimiter::hit($limit, 600);

            throw new DomainException('Mã xác nhận sai hoặc đã hết hạn.');
        }
    }

    private function codeKey(User $actor, Payout $payout, bool $forCancellation = false): string
    {
        $prefix = $forCancellation ? 'payout-cancel-code:' : 'payout-code:';

        return $prefix.$actor->id.':'.$payout->id.':'.hash('sha256', session()->getId());
    }

    private function ensureCanConfirmWithCode(Payout $payout): void
    {
        if (! $payout->canConfirmWithCode()) {
            throw new DomainException('Hãy bắt đầu chuyển khoản hoặc chuyển lệnh sang đối soát trước khi xác nhận.');
        }
    }

    private function ensureCanReportUnpaid(Payout $payout): void
    {
        if (! $payout->canReportUnpaid()) {
            throw new DomainException('Chỉ được hủy lệnh chuyển khoản đang đối soát và chưa ghi nhận giao dịch.');
        }
    }

    private function ensureOpen(Payout $payout): void
    {
        if (! $payout->isOpen()) {
            throw new DomainException('Lệnh chi trả đã được xử lý.');
        }
    }

    private function ensureRegisteredDestination(Payout $payout): void
    {
        if (! $payout->hasRegisteredDestination()) {
            throw new DomainException('Tài khoản trên lệnh cũ chưa khớp với tài khoản giảng viên đã lưu. Cần đối soát trước khi chi trả.');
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
            'correlation_key' => $payout->destination_snapshot['registration_id'] ?? $payout->destination_snapshot['wallet_code'] ?? null,
            'occurred_at' => now(),
        ])->save();
    }
}
