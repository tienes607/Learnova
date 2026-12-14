<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

trait ListsRecordsByStatus
{
    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('Tất cả')];

        foreach (static::STATUS_LABELS as $status => $label) {
            $tabs[$status] = Tab::make($label)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        $status = $this->tableFilters['status']['value'] ?? null;

        if (is_string($status) && isset($this->getCachedTabs()[$status])) {
            return $status;
        }

        return parent::getDefaultActiveTab();
    }
}
