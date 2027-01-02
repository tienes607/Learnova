<?php

namespace App\Filament\Support;

use App\Models\RevenuePolicy;
use App\Services\RevenueSplit;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\Gate;

class RevenuePolicyPreview
{
    /** @return array{message: string}|array{proposed: array, current: ?array, version: ?int} */
    public static function calculate(mixed $amount, mixed $share, mixed $fee, mixed $rule): array
    {
        Gate::authorize('create', RevenuePolicy::class);

        if ((! is_string($amount) && ! is_int($amount)) || ! preg_match('/^[1-9][0-9]{0,16}$/D', (string) $amount)) {
            return ['message' => 'Nhập số tiền nguyên dương, tối đa 17 chữ số, không dùng dấu phân cách.'];
        }

        foreach ([$share, $fee] as $percent) {
            if (! is_numeric($percent) || ! preg_match(RevenuePolicy::PERCENT_PATTERN, (string) $percent) || $percent > 100) {
                return ['message' => 'Nhập tỷ lệ giảng viên và phí cổng từ 0 đến 100%, tối đa 4 chữ số thập phân.'];
            }
        }
        if (! is_string($rule) || ! isset(RevenuePolicy::FEE_RULES[$rule])) {
            return ['message' => 'Chọn quy tắc phí cổng để xem kết quả.'];
        }

        $policy = (new RevenuePolicy)->forceFill([
            'instructor_rate' => (string) BigDecimal::of($share)->dividedBy(100, 6),
            'gateway_fee_rate' => (string) BigDecimal::of($fee)->dividedBy(100, 6),
            'fee_rule' => $rule,
        ]);
        $current = RevenuePolicy::query()->effectiveAt(now())->first();

        return [
            'proposed' => self::split((string) $amount, $policy),
            'current' => $current ? self::split((string) $amount, $current) : null,
            'version' => $current?->version,
        ];
    }

    /** @return array{amount: string, basis: string, fee: string, instructor: string, platform: string} */
    private static function split(string $amount, RevenuePolicy $policy): array
    {
        $split = RevenueSplit::forPolicy($amount, $policy);
        $basis = BigInteger::of($amount)->minus($split['fee_before_split']);

        return [
            'amount' => $amount,
            'basis' => (string) $basis,
            'fee' => $split['gateway_fee_amount'],
            'instructor' => $split['instructor_amount'],
            'platform' => (string) BigInteger::of($amount)->minus($split['gateway_fee_amount'])->minus($split['instructor_amount']),
        ];
    }
}
