<?php

namespace App\Filament\Support;

trait RemembersNewFormData
{
    /**
     * "Create another" fills a fresh form after Filament remembers the submitted values.
     */
    protected function afterFill(): void
    {
        $this->rememberData();
    }
}
