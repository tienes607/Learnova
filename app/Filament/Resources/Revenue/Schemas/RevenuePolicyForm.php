<?php

namespace App\Filament\Resources\Revenue\Schemas;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

class RevenuePolicyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Điều khoản')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('instructor_share_pct')
                        ->label('Tỷ lệ giảng viên')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->step(0.0001)
                        ->regex('/^\d+(?:\.\d{1,4})?$/D')
                        ->validationMessages(['regex' => 'Nhập tỷ lệ với tối đa 4 chữ số thập phân.'])
                        ->required()
                        ->suffix('%')
                        ->helperText('Nền tảng nhận phần doanh thu còn lại.'),

                    TextInput::make('waiting_period_days')
                        ->label('Thời gian chờ chi trả')
                        ->integer()
                        ->minValue(0)
                        ->maxValue(4294967295)
                        ->suffix('ngày')
                        ->required(),

                    Text::make('Tỷ lệ chia tính trên số tiền đã thanh toán trước phí cổng. Nền tảng chịu phí cổng thanh toán. Phần giảng viên được làm tròn đến đồng theo quy tắc từ nửa đồng trở lên, phần còn lại thuộc nền tảng.')
                        ->columnSpanFull(),
                ]),

            Section::make('Hiệu lực')
                ->description('Thời gian hiển thị theo giờ Việt Nam.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    DateTimePicker::make('effective_from')
                        ->label('Hiệu lực từ')
                        ->timezone(RevenuePolicyResource::DISPLAY_TIMEZONE)
                        ->seconds(false)
                        ->required()
                        ->helperText('Nếu chính sách trước đó chưa có ngày kết thúc, hệ thống sẽ kết thúc chính sách đó tại mốc này khi lên lịch thay thế.'),

                    DateTimePicker::make('effective_to')
                        ->label('Hiệu lực đến')
                        ->timezone(RevenuePolicyResource::DISPLAY_TIMEZONE)
                        ->seconds(false)
                        ->after('effective_from')
                        ->validationMessages(['after' => 'Thời điểm kết thúc phải sau thời điểm bắt đầu.'])
                        ->helperText('Để trống nếu chưa xác định thời điểm kết thúc.'),
                ]),
        ]);
    }
}
