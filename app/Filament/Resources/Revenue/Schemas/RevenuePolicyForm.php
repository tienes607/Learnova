<?php

namespace App\Filament\Resources\Revenue\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class RevenuePolicyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Tên chính sách')
                ->required()
                ->maxLength(255),

            Textarea::make('description')
                ->label('Mô tả')
                ->nullable()
                ->columnSpanFull(),

            TextInput::make('instructor_share_pct')
                ->label('Phần giảng viên (%)')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->required()
                ->suffix('%'),

            TextInput::make('platform_fee_pct')
                ->label('Phí nền tảng (%)')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->required()
                ->suffix('%'),

            Toggle::make('is_default')
                ->label('Chính sách mặc định')
                ->default(false),

            DateTimePicker::make('effective_from')
                ->label('Hiệu lực từ')
                ->required(),

            DateTimePicker::make('effective_until')
                ->label('Hiệu lực đến')
                ->nullable(),
        ]);
    }
}
