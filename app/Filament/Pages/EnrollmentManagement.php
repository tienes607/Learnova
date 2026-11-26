<?php

namespace App\Filament\Pages;

use Filament\Support\Icons\Heroicon;

class EnrollmentManagement extends AdminPlaceholderPage
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $slug = 'enrollments';

    protected static ?string $navigationLabel = 'Quản lý ghi danh';

    protected static ?int $navigationSort = 1;
}
