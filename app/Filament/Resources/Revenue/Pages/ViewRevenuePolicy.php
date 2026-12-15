<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\RevenuePolicyResource;
use App\Models\RevenuePolicy;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ViewRevenuePolicy extends ViewRecord
{
    protected static string $resource = RevenuePolicyResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Chính sách doanh thu · Phiên bản '.$this->getRecord()->version;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Điều khoản')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('instructor_rate')
                        ->label('Tỷ lệ giảng viên')
                        ->state(fn (RevenuePolicy $record): float => (float) $record->instructor_rate * 100)
                        ->numeric(maxDecimalPlaces: 4, locale: 'vi')
                        ->suffix('%'),
                    TextEntry::make('platform_share')
                        ->label('Tỷ lệ nền tảng')
                        ->state(fn (RevenuePolicy $record): float => (1 - (float) $record->instructor_rate) * 100)
                        ->numeric(maxDecimalPlaces: 4, locale: 'vi')
                        ->suffix('%'),
                    TextEntry::make('waiting_period_days')
                        ->label('Thời gian chờ chi trả')
                        ->suffix(' ngày'),
                    TextEntry::make('eligibility_basis')
                        ->label('Bắt đầu tính thời gian chờ')
                        ->formatStateUsing(fn (): string => 'Khi thanh toán được xác minh'),
                    TextEntry::make('basis_rule')
                        ->label('Căn cứ tính')
                        ->formatStateUsing(fn (RevenuePolicy $record): string => $record->fee_rule === RevenuePolicy::SHARED_FEE
                            ? 'Số tiền sau khi trừ phí cổng' : 'Số tiền đã thanh toán trước phí cổng'),
                    TextEntry::make('fee_rule')
                        ->label('Phí cổng thanh toán')
                        ->formatStateUsing(fn (string $state): string => RevenuePolicy::FEE_RULES[$state]),
                    TextEntry::make('gateway_fee_rate')
                        ->label('Tỷ lệ phí')
                        ->state(fn (RevenuePolicy $record): float => (float) $record->gateway_fee_rate * 100)
                        ->numeric(maxDecimalPlaces: 4, locale: 'vi')->suffix('%'),
                    TextEntry::make('rounding_rule')
                        ->label('Làm tròn')
                        ->formatStateUsing(fn (): string => 'Phần giảng viên được làm tròn đến đồng. Từ nửa đồng trở lên thì làm tròn lên. Phần còn lại thuộc nền tảng.')
                        ->columnSpanFull(),
                ]),

            Section::make('Hiệu lực và phê duyệt')
                ->description('Thời gian hiển thị theo giờ Việt Nam.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('effective_from')
                        ->label('Hiệu lực từ')
                        ->dateTime('d/m/Y H:i:s', RevenuePolicyResource::DISPLAY_TIMEZONE),
                    TextEntry::make('effective_to')
                        ->label('Hiệu lực đến')
                        ->dateTime('d/m/Y H:i:s', RevenuePolicyResource::DISPLAY_TIMEZONE)
                        ->placeholder('Chưa xác định'),
                    TextEntry::make('approver.name')
                        ->label('Người phê duyệt'),
                    TextEntry::make('approved_at')
                        ->label('Thời điểm phê duyệt')
                        ->dateTime('d/m/Y H:i:s', RevenuePolicyResource::DISPLAY_TIMEZONE),
                ]),
        ]);
    }
}
