<?php

namespace App\Filament\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class CashFlowHistoryFilters
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    /** @param  array<string, mixed>  $filters */
    public static function applyDateRange(Builder $query, string $column, array $filters): Builder
    {
        $start = self::date($filters['startDate'] ?? null);
        $end = self::date($filters['endDate'] ?? null);

        return $query
            ->when($start, fn (Builder $query): Builder => $query->where($column, '>=', $start->utc()))
            ->when($end, fn (Builder $query): Builder => $query->where($column, '<', $end->addDay()->utc()));
    }

    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || Validator::make(['date' => $value], ['date' => 'required|date_format:Y-m-d'])->fails()) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE);
    }

    public static function courseId(mixed $value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }
}
