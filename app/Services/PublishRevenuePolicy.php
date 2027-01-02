<?php

namespace App\Services;

use App\Models\RevenuePolicy;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublishRevenuePolicy
{
    /**
     * @param  array{fee_rule?: string, gateway_fee_pct?: string|int|float, instructor_share_pct: string|int|float, waiting_period_days: string|int, effective_from: string, effective_to?: string|null}  $data
     */
    public function publish(User $approver, array $data): RevenuePolicy
    {
        Gate::forUser($approver)->authorize('create', RevenuePolicy::class);

        $data += ['fee_rule' => RevenuePolicy::PLATFORM_FEE, 'gateway_fee_pct' => 0];
        Validator::make($data, [
            'fee_rule' => ['required', Rule::in(array_keys(RevenuePolicy::FEE_RULES))],
            'gateway_fee_pct' => ['required', 'numeric', 'between:0,100', 'regex:'.RevenuePolicy::PERCENT_PATTERN],
        ])->validate();

        $effectiveFrom = CarbonImmutable::parse($data['effective_from']);
        $effectiveTo = isset($data['effective_to']) ? CarbonImmutable::parse($data['effective_to']) : null;
        $instructorRate = (string) BigDecimal::of($data['instructor_share_pct'])->dividedBy(100, 6);

        $publish = function () use ($approver, $data, $effectiveFrom, $effectiveTo, $instructorRate): RevenuePolicy {
            $latestVersion = RevenuePolicy::query()
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first(['version']);

            $overlappingPolicies = RevenuePolicy::query()
                ->where(fn (Builder $query) => $query
                    ->whereNull('effective_to')
                    ->orWhere('effective_to', '>', $effectiveFrom->format('Y-m-d H:i:s.u')))
                ->when($effectiveTo, fn (Builder $query, CarbonImmutable $end) => $query
                    ->where('effective_from', '<', $end->format('Y-m-d H:i:s.u')))
                ->lockForUpdate()
                ->limit(2)
                ->get();

            $approvedAt = now();
            $previousPolicy = $overlappingPolicies->first();

            if ($previousPolicy !== null) {
                if ($overlappingPolicies->count() > 1
                    || $previousPolicy->effective_to !== null
                    || $previousPolicy->effective_from >= $effectiveFrom
                    || $effectiveFrom < $approvedAt) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'Khoảng hiệu lực bị trùng với một chính sách đã lưu.',
                    ]);
                }

                $previousPolicy->forceFill(['effective_to' => $effectiveFrom])->save();
            }

            $shared = $data['fee_rule'] === RevenuePolicy::SHARED_FEE;
            $policy = new RevenuePolicy;
            $policy->forceFill([
                'version' => ($latestVersion?->version ?? 0) + 1,
                'instructor_rate' => $instructorRate,
                'basis_rule' => $shared ? 'net_paid_after_gateway_fee' : 'net_paid_before_gateway_fee',
                'fee_bearer' => $shared ? 'shared' : 'platform',
                'fee_rule' => $data['fee_rule'],
                'gateway_fee_rate' => (string) BigDecimal::of($data['gateway_fee_pct'])->dividedBy(100, 6),
                'rounding_rule' => 'half_up_instructor_remainder_platform',
                'waiting_period_days' => $data['waiting_period_days'],
                'eligibility_basis' => 'payment_verified_at',
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
                'approved_by' => $approver->getKey(),
                'approved_at' => $approvedAt,
            ])->save();

            $policy->auditLogs()->forceCreate([
                'action' => 'policy.published', 'actor_id' => $approver->id, 'occurred_at' => $approvedAt,
                'idempotency_key' => 'policy-publish-'.$policy->id,
                'before_data' => $previousPolicy ? ['version' => $previousPolicy->version, 'effective_to' => null] : null,
                'after_data' => $policy->only(['version', 'fee_rule', 'instructor_rate', 'gateway_fee_rate',
                    'waiting_period_days', 'effective_from', 'effective_to']),
            ]);

            return $policy;
        };

        return retry(
            3,
            fn (): RevenuePolicy => DB::transaction($publish, attempts: 5),
            when: fn (\Throwable $exception): bool => $exception instanceof UniqueConstraintViolationException,
        );
    }
}
