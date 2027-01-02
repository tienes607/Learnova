<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\OrderActivityTimeline;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Order;
use App\Models\Payment;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Exceptions\HttpResponseException;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Đơn hàng không tồn tại.')
                ->danger()
                ->send();

            throw new HttpResponseException(redirect(OrderResource::getUrl('index')));
        }

        $this->getRecord()->expireIfDue(now());
        $this->getRecord()->load([
            'buyer',
            'instructor',
            'payments' => fn (HasMany $payments): HasMany => $payments->with('reconciler:id,name')
                ->withExists('verifiedQueryNotifications')->latest()->orderByDesc('id'),
        ]);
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
                        ->label('Học viên')
                        ->placeholder('Tài khoản đã xóa'),

                    TextEntry::make('buyer.email')
                        ->label('Email học viên'),

                    TextEntry::make('course_title')
                        ->label('Tên khóa học'),

                    TextEntry::make('instructor.name')
                        ->label('Giảng viên')
                        ->placeholder('Tài khoản đã xóa'),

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
                        ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),

                    TextEntry::make('expires_at')
                        ->label('Hạn thanh toán')
                        ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),

                    TextEntry::make('paid_at')
                        ->label('Ngày thanh toán')
                        ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh')
                        ->placeholder('Chưa thanh toán'),
                ]),

            Section::make('Dòng thời gian đơn hàng')
                ->description('Theo giờ Việt Nam, từ lúc tạo đơn đến lần xử lý gần nhất.')
                ->collapsible()
                ->schema([
                    View::make('filament.components.order-activity-timeline')
                        ->viewData(fn (Order $record): array => ['events' => OrderActivityTimeline::events($record)]),
                ]),

            Section::make('Lịch sử giao dịch thanh toán')
                ->schema([
                    RepeatableEntry::make('payments')
                        ->hiddenLabel()
                        ->placeholder('Chưa có giao dịch thanh toán.')
                        ->columns(3)
                        ->schema([
                            TextEntry::make('provider')
                                ->label('Cổng thanh toán')
                                ->formatStateUsing(fn (string $state): string => strtoupper($state)),

                            TextEntry::make('provider_order_id')
                                ->label('Mã đơn phía cổng thanh toán')
                                ->copyable(),

                            TextEntry::make('provider_transaction_id')
                                ->label('Mã giao dịch của cổng')
                                ->copyable()
                                ->placeholder('Chưa có mã'),

                            TextEntry::make('amount')
                                ->label('Số tiền giao dịch')
                                ->money('VND'),

                            TextEntry::make('status')
                                ->label('Trạng thái thanh toán')
                                ->state(fn (Payment $record): PaymentDisplayStatus => PaymentDisplayStatus::forPayment($record, $this->getRecord()->settled_payment_id))
                                ->badge()
                                ->belowContent(fn (Payment $record): ?string => $record->id === $this->getRecord()->settled_payment_id
                                    ? 'Giao dịch đã chốt cho đơn'
                                    : null),

                            TextEntry::make('verification_source')
                                ->label('Nguồn xác minh')
                                ->formatStateUsing(fn (string $state, Payment $record): string => PaymentDisplayStatus::verificationSourceLabel($state, $record->provider))
                                ->placeholder('Chưa xác minh'),

                            TextEntry::make('reconciliation_status')
                                ->label('Trạng thái đối soát')
                                ->formatStateUsing(fn (string $state): string => PaymentDisplayStatus::reconciliationStatusLabel($state)),

                            TextEntry::make('reconciliation_reference')
                                ->label('Mã tham chiếu đối soát')
                                ->visible(fn (Payment $record): bool => filled($record->reconciliation_reference))
                                ->copyable(),

                            TextEntry::make('reconciled_at')
                                ->label('Thời điểm đối soát')
                                ->visible(fn (Payment $record): bool => $record->reconciled_at !== null)
                                ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),

                            TextEntry::make('reconciler.name')
                                ->label('Người đối soát')
                                ->visible(fn (Payment $record): bool => $record->reconciled_by !== null),

                            TextEntry::make('created_at')
                                ->label('Thời điểm tạo giao dịch')
                                ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),

                            TextEntry::make('verified_at')
                                ->label('Thời điểm xác minh')
                                ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh')
                                ->placeholder('Chưa xác minh'),

                            TextEntry::make('succeeded_at')
                                ->label('Thời điểm thanh toán thành công')
                                ->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh')
                                ->placeholder('Chưa có'),
                        ]),
                ]),
        ]);
    }
}
