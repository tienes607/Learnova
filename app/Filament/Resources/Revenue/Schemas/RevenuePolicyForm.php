<?php

namespace App\Filament\Resources\Revenue\Schemas;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use App\Models\RevenuePolicy;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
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
                        ->regex(RevenuePolicy::PERCENT_PATTERN)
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

                    Select::make('fee_rule')
                        ->label('Quy tắc phí cổng')
                        ->options(RevenuePolicy::FEE_RULES)
                        ->default(RevenuePolicy::PLATFORM_FEE)
                        ->required(),
                    TextInput::make('gateway_fee_pct')
                        ->label('Phí cổng thanh toán')
                        ->numeric()->default(0)->required()
                        ->minValue(0)->maxValue(100)->step(0.0001)
                        ->regex(RevenuePolicy::PERCENT_PATTERN)
                        ->suffix('%'),
                    Text::make('Phí tính trên số tiền thanh toán và làm tròn đến đồng. Nếu nền tảng chịu phí, phần giảng viên tính trên toàn bộ số tiền. Nếu trừ phí trước, hai bên chia số còn lại. Từ nửa đồng làm tròn lên.')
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
