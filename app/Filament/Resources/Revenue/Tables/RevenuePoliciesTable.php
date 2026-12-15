<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use App\Models\RevenuePolicy;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RevenuePoliciesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading('Chưa có chính sách doanh thu')
            ->columns([
                TextColumn::make('version')
                    ->label('Phiên bản')
                    ->sortable(),

                TextColumn::make('instructor_rate')
                    ->label('Tỷ lệ giảng viên')
                    ->state(fn (RevenuePolicy $record): float => (float) $record->instructor_rate * 100)
                    ->numeric(maxDecimalPlaces: 4, locale: 'vi')
                    ->suffix('%')
                    ->sortable(),

                TextColumn::make('fee_rule')
                    ->label('Phí cổng')
                    ->formatStateUsing(fn (string $state): string => RevenuePolicy::FEE_RULES[$state])
                    ->description(fn (RevenuePolicy $record): string => ((float) $record->gateway_fee_rate * 100).' %'),
                TextColumn::make('waiting_period_days')
                    ->label('Chờ chi trả')
                    ->suffix(' ngày')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(function (RevenuePolicy $record): string {
                        $now = now();

                        return match (true) {
                            $record->effective_from > $now => 'Sắp có hiệu lực',
                            $record->effective_to !== null && $record->effective_to <= $now => 'Hết hiệu lực',
                            default => 'Đang hiệu lực',
                        };
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Đang hiệu lực' => 'success',
                        'Sắp có hiệu lực' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('effective_from')
                    ->label('Hiệu lực từ')
                    ->dateTime('d/m/Y H:i', RevenuePolicyResource::DISPLAY_TIMEZONE)
                    ->sortable(),

                TextColumn::make('effective_to')
                    ->label('Hiệu lực đến')
                    ->dateTime('d/m/Y H:i', RevenuePolicyResource::DISPLAY_TIMEZONE)
                    ->placeholder('Chưa xác định')
                    ->sortable(),

                TextColumn::make('approver.name')
                    ->label('Người phê duyệt'),
            ])
            ->recordActions([
                ViewAction::make()->label('Xem chi tiết'),
            ])
            ->defaultSort('version', 'desc');
    }
}
