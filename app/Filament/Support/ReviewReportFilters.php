<?php

namespace App\Filament\Support;

use Carbon\Carbon;
use DateTimeImmutable;

class ReviewReportFilters
{
    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{0: Carbon|null, 1: Carbon|null, 2: int|string|null}
     */
    public static function fromFilters(?array $filters): array
    {
        $categoryId = $filters['categoryId'] ?? null;

        return [
            self::date($filters['startDate'] ?? null)?->startOfDay(),
            self::date($filters['endDate'] ?? null)?->endOfDay(),
            is_int($categoryId) || (is_string($categoryId) && ctype_digit($categoryId)) ? $categoryId : null,
        ];
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? Carbon::instance($date) : null;
    }
}
