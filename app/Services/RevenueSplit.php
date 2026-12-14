<?php

namespace App\Services;

use App\Models\RevenuePolicy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class RevenueSplit
{
    /** @return array{gateway_fee_amount: string, fee_before_split: string, instructor_amount: string, platform_amount: string, rounding_delta: string} */
    public static function forPolicy(string $amount, RevenuePolicy $policy): array
    {
        $gross = BigDecimal::of($amount);
        $fee = $gross->multipliedBy($policy->gateway_fee_rate)->toScale(0, RoundingMode::HALF_UP);
        $deduction = $policy->fee_rule === RevenuePolicy::SHARED_FEE ? $fee : BigDecimal::zero();

        return [
            'gateway_fee_amount' => (string) $fee,
            'fee_before_split' => (string) $deduction,
            ...self::calculate((string) $gross->minus($deduction), $policy->instructor_rate),
        ];
    }

    /** @return array{instructor_amount: string, platform_amount: string, rounding_delta: string} */
    public static function calculate(string $amount, string $instructorRate): array
    {
        $basis = BigDecimal::of($amount);
        $share = $basis->multipliedBy($instructorRate);
        $rounded = $share->toScale(0, RoundingMode::HALF_UP);

        return [
            'instructor_amount' => (string) $rounded,
            'platform_amount' => (string) $basis->minus($rounded),
            'rounding_delta' => (string) $rounded->minus($share)->toScale(6),
        ];
    }
}
