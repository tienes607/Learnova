<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CashFlowHistoryFilters;
use App\Models\User;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

abstract class CashFlowHistoryTableWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected function makeTable(): Table
    {
        return parent::makeTable()
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table']);
    }

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isActive() && in_array($user->role, ['admin', 'instructor'], true);
    }

    public function mount(): void
    {
        abort_unless(static::canView(), 403);
    }

    public function updatedPageFilters(): void
    {
        $this->resetPage();
    }

    protected function instructorId(): ?int
    {
        abort_unless(static::canView(), 403);

        return auth()->user()->role === 'instructor' ? (int) auth()->id() : null;
    }

    protected function courseId(): ?int
    {
        return CashFlowHistoryFilters::courseId($this->pageFilters['courseId'] ?? null);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function filterDateRange(Builder $query, string $column): Builder
    {
        $start = CashFlowHistoryFilters::date($this->pageFilters['startDate'] ?? null);
        $end = CashFlowHistoryFilters::date($this->pageFilters['endDate'] ?? null);

        return $query
            ->when($start, fn (Builder $query): Builder => $query->where($column, '>=', $start->utc()))
            ->when($end, fn (Builder $query): Builder => $query->where($column, '<', $end->addDay()->utc()));
    }
}
