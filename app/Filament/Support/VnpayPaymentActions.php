<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RevenuePolicy;
use App\Services\AllocatePaymentRevenue;
use App\Services\ReconcileVnpayPayments;
use App\Services\ReviewOverduePayment;
use App\Services\SettlePurchase;
use App\Services\VnpayGateway;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class VnpayPaymentActions
{
    /** @param Builder<Payment> $query */
    public static function withContext(Builder $query): Builder
    {
        return $query->with(['order', 'reconciler:id,name', 'assignedAdmin:id,name,status,role,deleted_at'])->withExists([
            'allocation',
            'grant',
            'verifiedQueryNotifications',
            'order as has_course_grant' => fn (Builder $order): Builder => $order->whereExists(ReconciliationCases::courseGrant()),
        ]);
    }

    /** @return list<Action> */
    public static function make(): array
    {
        return [
            Action::make('check_vnpay')
                ->label('Kiểm tra với VNPAY')
                ->authorize(Gate::allows('viewAny', Order::class))
                ->visible(fn (Payment $record, VnpayGateway $gateway): bool => $record->environment === Payment::revenueEnvironment()
                    && $gateway->canQuery($record))
                ->action(function (Payment $record, ReconcileVnpayPayments $reconciliation): void {
                    Gate::authorize('view', $record->order);
                    if ($record->environment !== Payment::revenueEnvironment() || ! $reconciliation->check($record)) {
                        Notification::make()->title('Chưa có kết quả mới từ VNPAY.')
                            ->body('Giữ nguyên giao dịch và kiểm tra lại sau một phút.')->warning()->send();

                        return;
                    }

                    $record->refresh();
                    $notice = Notification::make();
                    if ($record->reconciliation_status === 'required') {
                        $notice->title('Đã xác minh thanh toán. Cần đối soát giao dịch.')->warning();
                    } elseif ($record->status === 'succeeded') {
                        $notice->title('VNPAY xác nhận thanh toán thành công.')->success();
                    } else {
                        $notice->title('VNPAY xác nhận thanh toán thất bại.')->warning();
                    }
                    $notice->send();
                }),
            Action::make('claim_review')
                ->label('Tiếp nhận đối soát')
                ->authorize(Gate::allows('create', RevenuePolicy::class))
                ->visible(fn (Payment $record): bool => $record->environment === Payment::revenueEnvironment()
                    && ($record->isOverdueForReview() || $record->reconciliation_status === 'required')
                    && ($record->assignedAdmin === null || $record->assignedAdmin->trashed() || ! $record->assignedAdmin->isActive() || $record->assignedAdmin->role !== 'admin'))
                ->requiresConfirmation()
                ->action(function (Payment $record, ReviewOverduePayment $review): void {
                    try {
                        $review->claim(auth()->user(), $record);
                        Notification::make()->title('Đã tiếp nhận giao dịch.')->success()->send();
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('confirm_uncharged')
                ->label('Xác nhận chưa thu tiền')
                ->authorize(Gate::allows('create', RevenuePolicy::class))
                ->visible(fn (Payment $record): bool => $record->isOverdueForReview() && $record->assigned_admin_id === auth()->id())
                ->requiresConfirmation()
                ->modalDescription(fn (Payment $record): string => "Giao dịch {$record->provider_order_id} · ".Course::formatVnd($record->amount)
                    .'. Chỉ xác nhận khi có chứng từ VNPAY cho biết chưa thu tiền. Học viên sẽ có thể thanh toán lại.')
                ->schema([
                    TextInput::make('reference')->label('Mã chứng từ xác nhận của VNPAY')->required()->maxLength(200),
                    Textarea::make('reason')->label('Kết quả kiểm tra chứng từ')->required()->maxLength(500),
                ])
                ->modalSubmitActionLabel('Xác nhận và thông báo học viên')
                ->action(function (Payment $record, array $data, ReviewOverduePayment $review): void {
                    try {
                        $review->confirmUncharged(auth()->user(), $record, $data['reference'], $data['reason']);
                        Notification::make()->title('Đã xác nhận chưa thu tiền.')->success()->send();
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('settle_late_payment')
                ->label('Xác nhận cấp quyền học')
                ->authorize(Gate::allows('create', RevenuePolicy::class))
                ->visible(fn (Payment $record): bool => $record->requiresLateReconciliation($record->order)
                    && ! $record->allocation_exists && ! $record->grant_exists && ! $record->has_course_grant)
                ->requiresConfirmation()
                ->modalDescription(fn (Payment $record): string => self::transactionSummary($record)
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
                ->modalDescription(fn (Payment $record): string => self::transactionSummary($record)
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
        ];
    }

    private static function transactionSummary(Payment $record): string
    {
        return "Đơn {$record->order->order_number} ({$record->order->statusLabel()}) · Giao dịch VNPAY {$record->provider_transaction_id} · "
            .Course::formatVnd($record->amount).'.';
    }
}
