<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Payment;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class MomoPayments extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.momo-payments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $slug = 'sales/momo-payments';

    protected static ?string $title = 'Thanh toán MoMo';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected static string|UnitEnum|null $navigationGroup = 'Bán hàng';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return OrderResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->query(Payment::query()->where('provider', 'momo'))
            ->columns([
                TextColumn::make('order.order_number')
                    ->label('Mã đơn hàng')
                    ->searchable(),

                TextColumn::make('provider_order_id')
                    ->label('Mã đơn phía MoMo')
                    ->searchable(),

                TextColumn::make('provider_transaction_id')
                    ->label('Mã giao dịch MoMo')
                    ->searchable()
                    ->copyable()
                    ->placeholder('Chưa có mã'),

                TextColumn::make('environment')
                    ->label('Môi trường')
                    ->formatStateUsing(fn (string $state): string => $state === 'production' ? 'Thực tế' : 'Thử nghiệm'),

                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->money('VND')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Trạng thái thanh toán')
                    ->state(fn (Payment $record): PaymentDisplayStatus => PaymentDisplayStatus::forPayment($record))
                    ->badge(),

                TextColumn::make('verification_source')
                    ->label('Nguồn xác minh')
                    ->formatStateUsing(fn (string $state): string => PaymentDisplayStatus::verificationSourceLabel($state))
                    ->placeholder('Chưa xác minh'),

                TextColumn::make('created_at')
                    ->label('Thời điểm tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Chưa có giao dịch MoMo.')
            ->recordUrl(fn (Payment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id]));
    }
}
