<?php

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

trait HandlesMissingTableRecords
{
    protected function resolveTableRecord(?string $key): ?Model
    {
        $record = parent::resolveTableRecord($key);

        if ($key !== null && $record === null) {
            Notification::make()->title(static::MISSING_RECORD_MESSAGE)->danger()->send();
        }

        return $record;
    }
}
