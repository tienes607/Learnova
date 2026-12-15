<?php

namespace App\Filament\Widgets;

use App\Filament\Support\HandlesChartLoadFailures;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

abstract class DashboardChartWidget extends ChartWidget
{
    use HandlesChartLoadFailures;

    #[Locked]
    public ?string $reportUrl = null;

    public function getHeading(): string|Htmlable|null
    {
        if ($this->reportUrl === null) {
            return parent::getHeading();
        }

        return new HtmlString(view('filament.widgets.chart-report-link', [
            'heading' => $this->heading,
            'url' => $this->reportUrl,
        ])->render());
    }
}
