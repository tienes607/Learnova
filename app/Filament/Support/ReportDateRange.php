<?php

namespace App\Filament\Support;

use Carbon\Carbon;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

final class ReportDateRange
{
    private function __construct(public readonly ?Carbon $start, public readonly ?Carbon $end) {}

    /** @param array<string, mixed>|null $filters */
    public static function fromFilters(?array $filters): self
    {
        return new self(
            self::date($filters['startDate'] ?? null)?->startOfDay(),
            self::date($filters['endDate'] ?? null)?->endOfDay(),
        );
    }

    /** @param array<string, mixed>|null $filters */
    public static function isAllTime(?array $filters): bool
    {
        return ($filters['period'] ?? null) === 'all_time'
            && blank($filters['startDate'] ?? null)
            && blank($filters['endDate'] ?? null);
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @param  Closure(): ?string  $firstDate
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function withThirtyDayDefault(?array $filters, Closure $firstDate): array
    {
        $range = self::fromFilters($filters);
        $end = $range->end ?? Carbon::now();

        if (self::isAllTime($filters)) {
            $first = Carbon::parse(once($firstDate) ?? $end);

            return [$first->min($end)->copy()->startOfDay(), $end];
        }

        $days = match ($filters['period'] ?? null) {
            '7_days' => 7,
            '3_months' => 90,
            '12_months' => 365,
            default => 30,
        };

        return [$range->start ?? $end->copy()->subDays($days - 1)->startOfDay(), $end];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function apply(Builder $query, string $column): Builder
    {
        return $query
            ->when($this->start, fn (Builder $query): Builder => $query->where($column, '>=', $this->start->format('Y-m-d H:i:s.u')))
            ->when($this->end, fn (Builder $query): Builder => $query->where($column, '<=', $this->end->format('Y-m-d H:i:s.u')));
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
