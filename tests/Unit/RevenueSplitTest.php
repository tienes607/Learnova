<?php

use App\Services\RevenueSplit;

test('revenue rounds the instructor share to whole VND and assigns the remainder to the platform', function (
    string $amount, string $rate, string $instructor, string $platform, string $delta
): void {
    expect(RevenueSplit::calculate($amount, $rate))->toBe([
        'instructor_amount' => $instructor,
        'platform_amount' => $platform,
        'rounding_delta' => $delta,
    ]);
})->with([
    'zero rate' => ['99.00', '0', '0', '99.00', '0.000000'],
    'full rate above floating point precision' => ['99999999999999999.00', '1', '99999999999999999', '0.00', '0.000000'],
    'below half' => ['1.00', '0.499999', '0', '1.00', '-0.499999'],
    'exact half' => ['499005.00', '0.700000', '349304', '149701.00', '0.500000'],
]);
