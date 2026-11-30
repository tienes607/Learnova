<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\InstructorPanelProvider;
use App\Providers\FolioServiceProvider;
use App\Providers\VoltServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    InstructorPanelProvider::class,
    FolioServiceProvider::class,
    VoltServiceProvider::class,
];
