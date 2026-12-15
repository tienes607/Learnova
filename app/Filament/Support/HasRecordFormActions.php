<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Illuminate\Support\Traits\Localizable;

use function Filament\Support\original_request;

trait HasRecordFormActions
{
    use Localizable {
        withLocale as private;
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return $this->withLocale('vi', fn (): array => parent::getFormActions());
    }

    protected function getCancelFormAction(): Action
    {
        $previousUrl = $this->previousUrl ?? '';
        $canReturn = str_starts_with($previousUrl, url('/').'/')
            && strtok($previousUrl, '?#') !== original_request()->url();

        return Action::make('cancel')
            ->label('Hủy')
            ->color('gray')
            ->extraAttributes(['data-panel-back' => true])
            ->url($canReturn ? $previousUrl : $this->getResourceUrl());
    }
}
