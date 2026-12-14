<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Resources\Revenue\Schemas\PayoutDestinationEntries;
use App\Filament\Resources\Revenue\Schemas\PayoutItemsEntry;
use App\Filament\Support\DownloadPayoutEvidenceAction;
use App\Models\Payout;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ViewPayout extends ViewRecord
{
    protected static string $resource = PayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('send_confirmation_code')
                ->label('Gửi mã xác nhận')
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->authorize('confirm')
                ->visible(fn (Payout $record): bool => $record->method !== Payout::VNPAY_SANDBOX && $record->isOpen() && $record->hasRegisteredDestination())
                ->action(fn (Action $action, Payout $record, ManageInstructorPayouts $payouts) => $this->runPayoutAction(
                    $action,
                    fn () => $payouts->sendConfirmationCode(auth()->user(), $record),
                    'Đã gửi mã xác nhận qua email.',
                )),
            Action::make('pay_vnpay')
                ->label(fn (Payout $record): string => $record->approved_at ? 'Tiếp tục thanh toán VNPAY' : 'Thanh toán qua VNPAY')
                ->icon(Heroicon::OutlinedCreditCard)
                ->authorize('confirm')
                ->visible(fn (Payout $record): bool => $record->method === Payout::VNPAY_SANDBOX && $record->hasRegisteredDestination()
                    && ($record->status === 'requested' || ($record->status === 'processing' && $record->approved_at?->addHour()->isFuture())))
                ->action(function (Action $action, Payout $record, ManageInstructorPayouts $payouts): void {
                    try {
                        $this->redirect($payouts->startVnpay(auth()->user(), $record, request()->ip()));
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->danger()->send();
                        $action->halt();
                    }
                }),
            Action::make('confirm_payout')
                ->label(fn (Payout $record): string => $record->method === Payout::DEMO_WALLET ? 'Chuyển tiền demo' : 'Xác nhận đã chi trả')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->authorize('confirm')
                ->visible(fn (Payout $record): bool => $record->method !== Payout::VNPAY_SANDBOX && $record->isOpen() && $record->hasRegisteredDestination())
                ->modalDescription(fn (Payout $record): string => $record->method === Payout::DEMO_WALLET
                    ? 'Nhập mã xác nhận để chuyển tiền mô phỏng từ ví Learnova sang ví giảng viên.'
                    : 'Đối chiếu số tiền, ngân hàng và tài khoản trên biên nhận với lệnh này trước khi xác nhận.')
                ->schema([
                    TextEntry::make('amount')->label('Số tiền trên lệnh')->state(fn (Payout $record): string => $record->amount)->money('VND'),
                    ...PayoutDestinationEntries::make(),
                    TextInput::make('external_reference')->label('Mã giao dịch ngân hàng')
                        ->hidden(fn (Payout $record): bool => $record->method === Payout::DEMO_WALLET)->required()->trim()->maxLength(200),
                    FileUpload::make('evidence')
                        ->label('Ảnh biên nhận')
                        ->hidden(fn (Payout $record): bool => $record->method === Payout::DEMO_WALLET)
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(5120)
                        ->storeFiles(false)
                        ->required(),
                    TextInput::make('code')->label('Mã xác nhận qua email')->password()->inputMode('numeric')->required()->rules(['digits:6']),
                ])
                ->action(fn (Action $action, Payout $record, array $data, ManageInstructorPayouts $payouts) => $this->runPayoutAction(
                    $action,
                    fn () => $record->method === Payout::DEMO_WALLET
                        ? $payouts->confirmDemoWallet(auth()->user(), $record, $data['code'])
                        : $payouts->confirm(auth()->user(), $record, $data['external_reference'], $data['evidence'], $data['code']),
                    'Đã xác nhận chi trả thành công.',
                )),
            Action::make('cancel_payout')
                ->label('Hủy lệnh chi trả')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->authorize('cancel')
                ->visible(fn (Payout $record): bool => $record->canCancel())
                ->modalDescription(fn (Payout $record): string => match ($record->method) {
                    Payout::DEMO_WALLET => 'Hủy lệnh sẽ giải phóng phần doanh thu đang giữ cho lần chuyển ví này.',
                    Payout::VNPAY_SANDBOX => 'Chỉ hủy sau khi đã kiểm tra trên VNPAY rằng lệnh chưa được thanh toán.',
                    default => 'Chỉ hủy khi khoản chuyển chưa được thực hiện hoặc ngân hàng đã xác nhận giao dịch thất bại.',
                })
                ->schema([Textarea::make('reason')->label('Lý do hủy')->required()->maxLength(1000)])
                ->action(fn (Action $action, Payout $record, array $data, ManageInstructorPayouts $payouts) => $this->runPayoutAction(
                    $action,
                    fn () => $payouts->cancel(auth()->user(), $record, $data['reason']),
                    'Đã hủy lệnh và giải phóng số dư đang giữ.',
                )),
            DownloadPayoutEvidenceAction::make(),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin chi trả')
                ->extraAttributes(fn (Payout $record): array => $record->method === Payout::VNPAY_SANDBOX
                    && in_array($record->status, ['processing', 'unknown'], true) ? ['wire:poll.10s' => '$refresh'] : [])
                ->columns(2)
                ->schema([
                    TextEntry::make('payout_number')->label('Mã chi trả')->copyable(),
                    TextEntry::make('status')->label('Trạng thái')->badge()
                        ->formatStateUsing(fn (string $state): string => Payout::STATUS_LABELS[$state] ?? $state)
                        ->color(fn (Payout $record): string => $record->statusColor()),
                    TextEntry::make('instructor.name')->label('Giảng viên')->placeholder('—'),
                    TextEntry::make('instructor.email')->label('Email giảng viên')->placeholder('—'),
                    TextEntry::make('amount')->label('Số tiền')
                        ->formatStateUsing(fn (string $state, InstructorRevenueSummary $summary): string => $summary->formatAmount($state)),
                    TextEntry::make('environment')->label('Môi trường')->badge()
                        ->formatStateUsing(fn (string $state): string => $state === 'sandbox' ? 'Thử nghiệm' : 'Thực tế'),
                    TextEntry::make('external_reference')->label('Mã giao dịch')->placeholder('—')->copyable(),
                    TextEntry::make('failure_reason')->label('Lý do hủy hoặc thất bại')
                        ->visible(fn (Payout $record): bool => filled($record->failure_reason)),
                    TextEntry::make('creator.name')->label('Người tạo lệnh')->placeholder('—'),
                    TextEntry::make('created_at')->label('Ngày tạo')->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),
                    TextEntry::make('confirmer.name')->label('Người xác nhận')->placeholder('—'),
                    TextEntry::make('confirmed_at')->label('Ngày xác nhận')->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh')->placeholder('—'),
                    TextEntry::make('paid_at')->label('Ngày ghi nhận chi trả')->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh')->placeholder('—'),
                ]),
            Section::make('Thông tin chuyển khoản')
                ->columns(2)
                ->schema([
                    TextEntry::make('method')->label('Phương thức')
                        ->formatStateUsing(fn (string $state): string => Payout::METHOD_LABELS[$state] ?? $state),
                    TextEntry::make('channel_account')->label('Tài khoản chuyển tiền'),
                    ...PayoutDestinationEntries::make(),
                    TextEntry::make('legacy_destination_warning')->label('Cần đối soát')
                        ->state('Tài khoản trên lệnh cũ chưa khớp với tài khoản giảng viên đã lưu. Kiểm tra giao dịch trước khi chuyển tiền hoặc hủy lệnh.')
                        ->visible(fn (Payout $record): bool => $record->isOpen() && ! $record->hasRegisteredDestination())
                        ->columnSpanFull(),
                ]),
            PayoutItemsEntry::make()->columnSpanFull(),
        ]);
    }

    private function runPayoutAction(Action $action, callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (DomainException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
            $action->halt();
        }

        $this->getRecord()->refresh();
        Notification::make()->title($message)->success()->send();
    }
}
