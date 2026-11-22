<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\PayoutResource;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewPayout extends ViewRecord
{
    protected static string $resource = PayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin Chi trả')
                ->columns(2)
                ->schema([
                    TextEntry::make('payout_number')
                        ->label('Mã chi trả')
                        ->copyable(),

                    TextEntry::make('status')
                        ->label('Trạng thái')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'pending' => 'Chờ xử lý',
                            'completed' => 'Đã chi',
                            'confirmed' => 'Đã xác nhận',
                            'failed' => 'Thất bại',
                            'cancelled' => 'Đã hủy',
                            default => $state,
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'pending' => 'warning',
                            'completed', 'confirmed' => 'success',
                            'failed' => 'danger',
                            'cancelled' => 'secondary',
                            default => 'secondary',
                        }),

                    TextEntry::make('instructor.name')
                        ->label('Giảng viên'),

                    TextEntry::make('instructor.email')
                        ->label('Email giảng viên'),

                    TextEntry::make('amount')
                        ->label('Số tiền')
                        ->money('VND'),

                    TextEntry::make('currency')
                        ->label('Đơn vị tiền tệ'),

                    TextEntry::make('method')
                        ->label('Phương thức chi trả')
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'bank_transfer' => 'Chuyển khoản',
                            default => $state,
                        }),

                    TextEntry::make('channel_account')
                        ->label('Tài khoản nhận tiền')
                        ->placeholder('Không có'),

                    TextEntry::make('external_reference')
                        ->label('Mã tham chiếu ngoài')
                        ->placeholder('Không có')
                        ->copyable(),

                    TextEntry::make('failure_reason')
                        ->label('Lý do thất bại')
                        ->placeholder('Không có'),

                    TextEntry::make('created_at')
                        ->label('Ngày tạo')
                        ->dateTime('d/m/Y H:i:s'),

                    TextEntry::make('confirmed_at')
                        ->label('Ngày xác nhận')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa xác nhận'),

                    TextEntry::make('paid_at')
                        ->label('Ngày chi trả')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa chi trả'),
                ]),

            Section::make('Thông tin Người thực hiện')
                ->columns(2)
                ->schema([
                    TextEntry::make('createdBy.name')
                        ->label('Người tạo lệnh'),

                    TextEntry::make('confirmedBy.name')
                        ->label('Người xác nhận')
                        ->placeholder('Chưa có'),
                ]),
        ]);
    }
}
