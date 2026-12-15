<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Course;
use App\Models\DemoWallet;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Services\AllocatePaymentRevenue;
use App\Services\InstructorRevenueSummary;
use App\Services\SettlePurchase;
use App\Services\VnpayGateway;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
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
        if (! Payment::usesSandbox()) {
            return 'VNPAY Sandbox đang tắt. Chỉ bật VNPAY_ALLOW_SANDBOX_IN_PRODUCTION trên bản chạy thử.';
        }

        $wallet = DemoWallet::query()->findOrFail(DemoWallet::PLATFORM);
        $gateway = app(VnpayGateway::class);
        $ipnUrl = $gateway->ipnUrl();

        return 'Ví demo Learnova · Số dư mô phỏng '.app(InstructorRevenueSummary::class)->formatAmount($wallet->balance())
            .($ipnUrl === null ? ' · '.$gateway->checkoutConfigurationError()
                : ' · Địa chỉ IPN cần đăng ký với VNPAY Sandbox là '.$ipnUrl);
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->query(Payment::query()->where('provider', 'vnpay')->with(['order', 'reconciler:id,name'])->withExists([
                'allocation',
                'grant',
                'verifiedQueryNotifications',
                'order as has_course_grant' => fn (Builder $order): Builder => $order->whereExists(Enrollment::query()
                    ->whereColumn('enrollments.user_id', 'orders.user_id')
                    ->whereColumn('enrollments.course_id', 'orders.course_id')
                    ->has('grant')),
            ]))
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
                    ->state(fn (Payment $record): PaymentDisplayStatus => PaymentDisplayStatus::forPayment($record, $record->order->settled_payment_id))
                    ->badge(),

                TextColumn::make('reconciliation_status')
                    ->label('Trạng thái đối soát')
                    ->formatStateUsing(fn (string $state): string => PaymentDisplayStatus::reconciliationStatusLabel($state))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'required' ? 'warning' : 'gray'),

                TextColumn::make('reconciliation_reference')
                    ->label('Mã tham chiếu đối soát')
                    ->placeholder('Chưa có')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reconciler.name')
                    ->label('Người đối soát')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reconciled_at')
                    ->label('Thời điểm đối soát')
                    ->dateTime('d/m/Y H:i:s')
                    ->toggleable(isToggledHiddenByDefault: true),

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
                Action::make('settle_late_payment')
                    ->label('Xác nhận cấp quyền học')
                    ->authorize(Gate::allows('create', RevenuePolicy::class))
                    ->visible(fn (Payment $record): bool => $record->requiresLateReconciliation($record->order)
                        && ! $record->allocation_exists && ! $record->grant_exists && ! $record->has_course_grant)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Payment $record): string => $this->transactionSummary($record)
                        .' Sau khi đối chiếu với VNPAY, xác nhận thanh toán để cấp quyền học và phân bổ doanh thu một lần.')
                    ->modalSubmitActionLabel('Xác nhận và cấp quyền')
                    ->action(function (Payment $record, SettlePurchase $purchases): void {
                        try {
                            $purchases->settleLatePayment(auth()->user(), $record);
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Đã cấp quyền học và phân bổ doanh thu.')->success()->send();
                    }),
                Action::make('record_external_refund')
                    ->label('Ghi nhận đã hoàn tiền')
                    ->color('warning')
                    ->authorize(Gate::allows('create', RevenuePolicy::class))
                    ->visible(fn (Payment $record): bool => $record->requiresExternalRefundReconciliation($record->order)
                        && ! $record->allocation_exists && ! $record->grant_exists)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Payment $record): string => $this->transactionSummary($record)
                        .' Nhập mã tham chiếu sau khi đã hoàn tiền cho học viên bên ngoài Learnova.')
                    ->schema([
                        TextInput::make('reference')
                            ->label('Mã tham chiếu hoàn tiền')
                            ->required()
                            ->maxLength(200),
                    ])
                    ->modalSubmitActionLabel('Ghi nhận đã hoàn tiền')
                    ->action(function (Payment $record, array $data, SettlePurchase $purchases): void {
                        try {
                            $purchases->recordExternalRefund(auth()->user(), $record, $data['reference']);
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Đã ghi nhận hoàn tiền bên ngoài.')->success()->send();
                    }),
                Action::make('allocate_revenue')
                    ->label('Phân bổ doanh thu')
                    ->authorize(Gate::allows('create', RevenuePolicy::class))
                    ->visible(fn (Payment $record): bool => $record->environment === Payment::revenueEnvironment()
                        && $record->status === 'succeeded' && $record->hasVerifiedGatewayResult()
                        && $record->reconciliation_status === 'required' && $record->order->settled_payment_id === $record->id && ! $record->allocation_exists)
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

    private function transactionSummary(Payment $record): string
    {
        return "Đơn {$record->order->order_number} ({$record->order->statusLabel()}) · Giao dịch VNPAY {$record->provider_transaction_id} · "
            .Course::formatVnd($record->amount).'.';
    }
}
