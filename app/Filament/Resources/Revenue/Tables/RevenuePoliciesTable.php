<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Models\RevenuePolicy;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RevenuePoliciesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Tên chính sách')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('instructor_share_pct')
                    ->label('Phần GV (%)')
                    ->suffix('%')
                    ->sortable(),

                TextColumn::make('platform_fee_pct')
                    ->label('Phí nền tảng (%)')
                    ->suffix('%')
                    ->sortable(),

                BadgeColumn::make('is_default')
                    ->label('Mặc định')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Có' : 'Không')
                    ->colors([
                        'success' => true,
                        'secondary' => false,
                    ]),

                TextColumn::make('effective_from')
                    ->label('Hiệu lực từ')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('effective_until')
                    ->label('Hiệu lực đến')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Vô hạn')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->actions([
                ActionGroup::make([
                    EditAction::make()->label('Sửa'),

                    DeleteAction::make()
                        ->label('Xóa')
                        ->disabled(fn (RevenuePolicy $record): bool => $record->is_default),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
