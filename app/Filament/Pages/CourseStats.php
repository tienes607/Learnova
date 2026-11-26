<?php

namespace App\Filament\Pages;

use Filament\Support\Icons\Heroicon;
use UnitEnum;

class CourseStats extends AdminPlaceholderPage
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $slug = 'reports/courses';

    protected static ?string $navigationLabel = 'Khóa học';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 4;
}
