<?php

namespace App\Filament\Support;

use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;

trait HasQuickReportPeriods
{
    use HasFiltersForm;

    /** @param list<Component> $additionalFilters */
    protected function reportFiltersSection(array $additionalFilters = [], ?string $defaultPeriod = 'allTime', ?string $timezone = null): Section
    {
        $today = CarbonImmutable::today($timezone);
        $dateMessages = [
            'after_or_equal' => 'Chọn khoảng thời gian hợp lệ.',
            'before_or_equal' => 'Chọn khoảng thời gian hợp lệ.',
            'date' => 'Chọn khoảng thời gian hợp lệ.',
        ];

        return Section::make()
            ->compact()
            ->schema([
                $this->quickPeriods($defaultPeriod, $today),
                DatePicker::make('startDate')
                    ->label('Từ ngày')
                    ->maxDate(fn (Get $get): mixed => $get('endDate') ?: $today)
                    ->validationMessages($dateMessages)
                    ->live()
                    ->afterStateUpdated(fn (Set $set): mixed => $set('period', null)),
                DatePicker::make('endDate')
                    ->label('Đến ngày')
                    ->minDate(fn (Get $get): mixed => $get('startDate') ?: null)
                    ->maxDate($today)
                    ->validationMessages($dateMessages)
                    ->live()
                    ->afterStateUpdated(fn (Set $set): mixed => $set('period', null)),
                ...$additionalFilters,
            ])
            ->columns(['md' => 2, 'xl' => 2 + count($additionalFilters)])
            ->footerActions([
                Action::make('clearFilters')
                    ->label('Xóa bộ lọc')
                    ->color('gray')
                    ->size('sm')
                    ->disabled(fn (): bool => ! array_filter($this->filters ?? [], filled(...)))
                    ->action(fn () => $this->clearFilters()),
            ])
            ->footerActionsAlignment(Alignment::End)
            ->columnSpanFull();
    }

    private function quickPeriods(?string $defaultPeriod, CarbonImmutable $today): Actions
    {
        $presets = [
            'allTime' => ['Toàn thời gian', null],
            'today' => ['Hôm nay', $today],
            'lastSevenDays' => ['7 ngày', $today->subDays(6)],
            'lastThirtyDays' => ['30 ngày', $today->subDays(29)],
            'lastThreeMonths' => ['3 tháng', $today->subDays(89)],
            'thisQuarter' => ['Quý này', $today->startOfQuarter()],
            'lastTwelveMonths' => ['12 tháng', $today->subDays(364)],
            'thisYear' => ['Năm nay', $today->startOfYear()],
        ];

        $actions = [];

        foreach ($presets as $name => [$label, $start]) {
            $startDate = $start?->toDateString();
            $endDate = $start === null ? null : $today->toDateString();

            $actions[] = Action::make($name)
                ->label($label)
                ->size('sm')
                ->color(fn (): string => $this->isQuickPeriodSelected($name, $startDate, $endDate, $defaultPeriod) ? 'primary' : 'gray')
                ->action(function () use ($name, $startDate, $endDate, $defaultPeriod): void {
                    $filters = $this->filters ?? [];
                    unset($filters['period']);

                    if ($name === 'allTime' && $defaultPeriod !== 'allTime') {
                        $filters['period'] = 'all_time';
                    }

                    $this->getFiltersForm()->fill([
                        ...$filters,
                        'startDate' => $startDate,
                        'endDate' => $endDate,
                    ]);
                    $this->updatedFilters();
                });
        }

        return Actions::make($actions)
            ->key('quickPeriods')
            ->label('Khoảng thời gian')
            ->columnSpanFull();
    }

    protected function usesDefaultThirtyDays(): bool
    {
        return blank($this->filters['startDate'] ?? null)
            && blank($this->filters['endDate'] ?? null)
            && in_array($this->filters['period'] ?? null, [null, '30_days'], true);
    }

    public function clearFilters(): void
    {
        $this->filters = null;
        $this->getFiltersForm()->fill();
        $this->updatedFilters();

        if ($this->persistsFiltersInSession()) {
            session()->forget($this->getFiltersSessionKey());
        }
    }

    private function isQuickPeriodSelected(string $name, ?string $startDate, ?string $endDate, ?string $defaultPeriod): bool
    {
        $start = $this->filters['startDate'] ?? null;
        $end = $this->filters['endDate'] ?? null;

        if (blank($start) && blank($end)) {
            return $name === match ($this->filters['period'] ?? null) {
                'all_time' => 'allTime',
                '7_days' => 'lastSevenDays',
                '30_days' => 'lastThirtyDays',
                '3_months' => 'lastThreeMonths',
                '12_months' => 'lastTwelveMonths',
                default => $defaultPeriod,
            };
        }

        return $start === $startDate && $end === $endDate;
    }
}
