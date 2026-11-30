<?php

namespace App\Filament\Pages;

use App\Services\InstructorQualityReportMetrics;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class InstructorQuality extends AdminPlaceholderPage implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.instructor-quality';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $slug = 'reports/instructor-quality';

    protected static ?string $navigationLabel = 'Đánh giá giảng viên';

    protected static ?string $title = 'Đánh giá giảng viên';

    protected ?string $subheading = 'Điểm trung bình và số lượt review công khai theo từng giảng viên.';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 7;

    public function mount(): void
    {
        $this->mountInteractsWithTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(app(InstructorQualityReportMetrics::class)->getInstructorQualityQuery())
            ->heading('Bảng xếp hạng chất lượng giảng viên')
            ->columns([
                TextColumn::make('name')
                    ->label('Giảng viên')
                    ->searchable(),

                TextColumn::make('average_rating')
                    ->label('Điểm trung bình')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $state === null
                        ? 'Chưa có đánh giá'
                        : number_format((float) $state, 1, ',', '.').' / 5')
                    ->color(fn (mixed $state): string => match (true) {
                        $state === null => 'gray',
                        (float) $state >= 4 => 'success',
                        (float) $state >= 3 => 'warning',
                        default => 'danger',
                    })
                    ->sortable(),

                TextColumn::make('review_count')
                    ->label('Số lượt đánh giá')
                    ->numeric()
                    ->alignCenter(),
            ])
            ->defaultSort('average_rating', 'desc')
            ->striped()
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('Chưa có giảng viên')
            ->emptyStateDescription('Báo cáo sẽ hiển thị khi hệ thống có giảng viên.');
    }
}
