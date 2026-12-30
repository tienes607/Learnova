<?php

namespace App\Services;

use App\Models\FinancialAdjustment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use Brick\Math\BigInteger;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AdjustRevenue
{
    /**
     * @param  array{request_key: string, reason: string, evidence: UploadedFile, instructor_delta?: string|int, platform_delta?: string|int, gateway_fee_delta?: string|int}  $data
     */
    public function record(User $actor, RevenueAllocation|FinancialAdjustment $target, string $kind, array $data): FinancialAdjustment
    {
        Gate::forUser($actor)->authorize('create', Payout::class);
        if (! in_array($kind, ['manual', 'gateway_fee_confirmation', 'reversal'], true)
            || ($kind === 'reversal') !== ($target instanceof FinancialAdjustment)) {
            throw new DomainException('Loại điều chỉnh không hợp lệ.');
        }

        $data['reason'] = Str::trim((string) ($data['reason'] ?? ''));
        $rules = [
            'request_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:1000'],
            'evidence' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];
        if ($kind === 'manual') {
            $rules['instructor_delta'] = $rules['platform_delta'] = ['required', 'regex:/^-?[0-9]{1,17}$/D'];
        } elseif ($kind === 'gateway_fee_confirmation') {
            $rules['gateway_fee_delta'] = ['required', 'regex:/^[0-9]{1,17}$/D'];
        }
        if (Validator::make($data, $rules)->fails()) {
            throw new DomainException('Kiểm tra số tiền nguyên VND, lý do và chứng từ ảnh hoặc PDF tối đa 5 MB.');
        }

        $file = $data['evidence'];
        $hash = hash_file('sha256', $file->getPathname());
        $disk = Storage::disk('local');
        $path = $hash ? $disk->putFileAs('adjustment-evidence', $file, Str::uuid().'.'.$file->extension(), 'private') : false;
        if (! $path) {
            throw new DomainException('Không lưu được chứng từ.');
        }

        try {
            $result = DB::transaction(function () use ($actor, $target, $kind, $data, $hash, $path): FinancialAdjustment {
                $admin = User::query()->sharedLock()->findOrFail($actor->id);
                Gate::forUser($admin)->authorize('create', Payout::class);

                $allocationId = $target instanceof FinancialAdjustment ? $target->allocation_id : $target->id;
                $instructorId = $target instanceof FinancialAdjustment ? $target->allocation->instructor_id : $target->instructor_id;
                User::withTrashed()->lockForUpdate()->findOrFail($instructorId);
                $allocation = RevenueAllocation::query()->where('instructor_id', $instructorId)->lockForUpdate()->findOrFail($allocationId);
                $payment = $allocation->payment()->verifiedSettlement()->first();
                if (! $payment || $payment->amount !== $allocation->basis_amount
                    || $payment->order->instructor_id !== $allocation->instructor_id || $allocation->recognized_at->isFuture()) {
                    throw new DomainException('Khoản thu chưa xác minh, sai môi trường hoặc dữ liệu không khớp.');
                }

                $key = 'adjust-'.$admin->id.'-'.$data['request_key'];
                $existing = FinancialAdjustment::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    throw new DomainException('Yêu cầu đã được ghi nhận. Hãy tải lại lịch sử.');
                }

                $original = null;
                $instructor = $platform = $fee = BigInteger::zero();
                if ($kind === 'reversal') {
                    $original = $allocation->adjustments()->lockForUpdate()->findOrFail($target->id);
                    if ($original->kind === 'reversal' || $original->effective_at->isFuture() || $original->reversal()->lockForUpdate()->first(['id'])) {
                        throw new DomainException('Điều chỉnh chưa hiệu lực hoặc đã được đảo.');
                    }
                    $instructor = BigInteger::of($original->instructor_delta)->negated();
                    $platform = BigInteger::of($original->platform_delta)->negated();
                    $fee = BigInteger::of($original->gateway_fee_delta)->negated();
                } elseif ($kind === 'gateway_fee_confirmation') {
                    $confirmed = $allocation->adjustments()->where('kind', $kind)
                        ->whereDoesntHave('reversal', fn (Builder $query): Builder => $query
                            ->where('effective_at', '<=', now()->format('Y-m-d H:i:s.u'))->sharedLock())
                        ->lockForUpdate()->first(['id']);
                    if ($allocation->gateway_fee_amount !== null || $confirmed) {
                        throw new DomainException('Khoản thu đã có phí cổng. Không ghi nhận phí lần thứ hai.');
                    }
                    $fee = BigInteger::of($data['gateway_fee_delta']);
                } else {
                    $instructor = BigInteger::of($data['instructor_delta']);
                    $platform = BigInteger::of($data['platform_delta']);
                    if ($instructor->isZero() && $platform->isZero()) {
                        throw new DomainException('Cần có ít nhất một khoản thay đổi khác 0.');
                    }
                }

                $basis = $instructor->plus($platform);
                if ($basis->abs()->isGreaterThan('99999999999999999')) {
                    throw new DomainException('Tổng điều chỉnh vượt giới hạn lưu trữ.');
                }
                $now = now();
                $entry = $allocation->adjustments()->forceCreate([
                    'kind' => $kind, 'reverses_id' => $original?->id, 'idempotency_key' => $key,
                    'instructor_delta' => (string) $instructor, 'platform_delta' => (string) $platform,
                    'basis_delta' => (string) $basis, 'gateway_fee_delta' => (string) $fee,
                    'reason' => $data['reason'], 'approved_by' => $admin->id, 'approved_at' => $now,
                    'effective_at' => $now, 'evidence_key' => $path, 'evidence_hash' => $hash,
                ]);
                $entry->auditLogs()->forceCreate([
                    'action' => 'adjustment.'.$kind, 'actor_id' => $admin->id, 'idempotency_key' => $key,
                    'allocation_id' => $allocation->id, 'payment_id' => $payment->id, 'reason' => $data['reason'],
                    'after_data' => $entry->only(['reverses_id', 'basis_delta', 'instructor_delta', 'platform_delta', 'gateway_fee_delta']),
                    'occurred_at' => $now,
                ]);

                return $entry;
            }, attempts: 3);
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        return $result;
    }
}
