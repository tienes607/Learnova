<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin đơn hàng')
                ->columns(2)
                ->schema([
                    TextEntry::make('order_number')
                        ->label('Mã đơn hàng')
                        ->copyable(),

                    TextEntry::make('status')
                        ->label('Trạng thái đơn hàng')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'pending' => 'Chờ thanh toán',
                            'paid' => 'Đã thanh toán',
                            'cancelled' => 'Đã hủy',
                            'expired' => 'Đã hết hạn',
                            default => $state,
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'pending' => 'warning',
                            'paid' => 'success',
                            'cancelled', 'expired' => 'danger',
                            default => 'secondary',
                        }),

                    TextEntry::make('buyer.name')
                        ->label('Học viên'),

                    TextEntry::make('buyer.email')
                        ->label('Email học viên'),

                    TextEntry::make('course_title')
                        ->label('Tên khóa học'),

                    TextEntry::make('instructor.name')
                        ->label('Giảng viên'),

                    TextEntry::make('list_price')
                        ->label('Giá niêm yết')
                        ->money('VND'),

                    TextEntry::make('discount_amount')
                        ->label('Giảm giá')
                        ->money('VND'),

                    TextEntry::make('amount')
                        ->label('Thành tiền')
                        ->money('VND')
                        ->weight('bold'),

                    TextEntry::make('currency')
                        ->label('Đơn vị tiền tệ'),

                    TextEntry::make('created_at')
                        ->label('Ngày tạo đơn')
                        ->dateTime('d/m/Y H:i:s'),

                    TextEntry::make('paid_at')
                        ->label('Ngày thanh toán')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa thanh toán'),
                ]),

            Section::make('Thông tin thanh toán (Payment)')
                ->schema([
                    TextEntry::make('payments.provider')
                        ->label('Nhà cung cấp')
                        ->placeholder('Chưa có giao dịch'),

                    TextEntry::make('payments.status')
                        ->label('Trạng thái thanh toán')
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => match ($state) {
                            'pending' => 'Đang xử lý',
                            'succeeded' => 'Thành công',
                            'failed' => 'Thất bại',
                            'refunded' => 'Hoàn tiền',
                            null => 'Chưa có',
                            default => $state,
                        }),

                    TextEntry::make('payments.amount')
                        ->label('Số tiền giao dịch')
                        ->money('VND')
                        ->placeholder('Chưa có'),

                    TextEntry::make('payments.provider_transaction_id')
                        ->label('Mã giao dịch nhà cung cấp')
                        ->copyable()
                        ->placeholder('Chưa có'),

                    TextEntry::make('payments.reconciliation_status')
                        ->label('Trạng thái đối soát')
                        ->placeholder('Chưa có'),

                    TextEntry::make('payments.succeeded_at')
                        ->label('Thời gian thanh toán thành công')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa có'),
                ]),
        ]);
    }
}
