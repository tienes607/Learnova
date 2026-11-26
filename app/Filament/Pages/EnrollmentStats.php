<?php

namespace App\Filament\Pages;

use Filament\Support\Icons\Heroicon;
use UnitEnum;

class EnrollmentStats extends AdminPlaceholderPage
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $slug = 'reports/enrollments';

    protected static ?string $navigationLabel = 'Ghi danh';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 5;
}
