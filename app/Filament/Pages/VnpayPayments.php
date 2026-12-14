<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\DemoWallet;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Services\AllocatePaymentRevenue;
use App\Services\InstructorRevenueSummary;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class VnpayPayments extends Page implements HasTable
{
    use HasTableWidthToggle;
    use InteractsWithTable;

    protected string $view = 'filament.pages.vnpay-payments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $slug = 'sales/vnpay-payments';

    protected static ?string $title = 'Thanh toán VNPAY';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected static string|UnitEnum|null $navigationGroup = 'Bán hàng';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return OrderResource::canViewAny();
    }

    public function getSubheading(): ?string
    {
        if (app()->isProduction()) {
            return null;
        }

        $wallet = DemoWallet::query()->findOrFail(DemoWallet::PLATFORM);

        return 'Ví demo Learnova · Số dư mô phỏng '.app(InstructorRevenueSummary::class)->formatAmount($wallet->balance());
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->query(Payment::query()->where('provider', 'vnpay')->withExists(['settledOrder', 'allocation']))
            ->columns([
                TextColumn::make('order.order_number')
                    ->label('Mã đơn hàng')
                    ->searchable(),

                TextColumn::make('provider_order_id')
                    ->label('Mã đơn phía VNPAY')
                    ->searchable(),

                TextColumn::make('provider_transaction_id')
                    ->label('Mã giao dịch VNPAY')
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

                TextColumn::make('reconciliation_status')
                    ->label('Trạng thái đối soát')
                    ->formatStateUsing(fn (string $state): string => PaymentDisplayStatus::reconciliationStatusLabel($state))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'required' ? 'warning' : 'gray'),

                TextColumn::make('verification_source')
                    ->label('Nguồn xác minh')
                    ->formatStateUsing(fn (string $state, Payment $record): string => PaymentDisplayStatus::verificationSourceLabel($state, $record->provider))
                    ->placeholder('Chưa xác minh'),

                TextColumn::make('created_at')
                    ->label('Thời điểm tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('needs_reconciliation')
                    ->label(PaymentDisplayStatus::reconciliationStatusLabel('required'))
                    ->query(fn (Builder $query): Builder => $query->where('reconciliation_status', 'required')),
            ])
            ->recordActions([
                Action::make('allocate_revenue')
                    ->label('Phân bổ doanh thu')
                    ->authorize(Gate::allows('create', RevenuePolicy::class))
                    ->visible(fn (Payment $record): bool => $record->environment === Payment::revenueEnvironment()
                        && $record->status === 'succeeded' && $record->verification_source === 'ipn'
                        && $record->reconciliation_status === 'required' && $record->settled_order_exists && ! $record->allocation_exists)
                    ->requiresConfirmation()
                    ->modalDescription('Áp dụng chính sách tại thời điểm VNPAY ghi nhận thanh toán và hoàn tất đối soát giao dịch này.')
                    ->modalSubmitActionLabel('Phân bổ')
                    ->action(function (Payment $record, AllocatePaymentRevenue $revenue): void {
                        try {
                            $revenue->reconcile(auth()->user(), $record);
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Đã phân bổ doanh thu.')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Chưa có giao dịch VNPAY.')
            ->recordUrl(fn (Payment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id]));
    }
}
