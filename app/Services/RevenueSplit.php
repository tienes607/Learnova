<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class RevenueSplit
{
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
