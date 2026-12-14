<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

trait HasTableWidthToggle
{
    public bool $isTableExpanded = false;

    public function mountHasTableWidthToggle(): void
    {
        $this->isTableExpanded = $this->getMaxContentWidth() === Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [$this->getTableWidthAction(), ...parent::getHeaderActions()];
    }

    protected function getTableWidthAction(): Action
    {
        return Action::make('toggleTableWidth')
            ->label(fn (): string => $this->isTableExpanded ? 'Thu gọn bảng' : 'Mở rộng bảng')
            ->icon(fn (): Heroicon => $this->isTableExpanded ? Heroicon::OutlinedArrowsPointingIn : Heroicon::OutlinedArrowsPointingOut)
            ->color('gray')
            ->extraAttributes(fn (): array => [
                'class' => 'table-width-toggle',
                'aria-expanded' => $this->isTableExpanded ? 'true' : 'false',
            ])
            ->action(function (): void {
                $this->isTableExpanded = ! $this->isTableExpanded;
            });
    }
}
