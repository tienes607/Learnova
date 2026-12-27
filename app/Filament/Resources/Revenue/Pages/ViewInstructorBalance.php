<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Resources\Revenue\Schemas\CreatePayoutForm;
use App\Filament\Support\ExportInstructorStatementAction;
use App\Models\Payout;
use App\Models\User;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use App\Services\UserAccountGovernance;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class ViewInstructorBalance extends ViewRecord
{
    protected static string $resource = InstructorBalanceResource::class;

    protected function getHeaderActions(): array
    {
        /** @var User $instructor */
        $instructor = $this->getRecord();

        return [
            ExportInstructorStatementAction::make($instructor),
            $this->restrictionAction(true),
            $this->restrictionAction(false),
            Action::make('create_payout')
                ->label('Tạo lệnh chi trả')
                ->icon(Heroicon::OutlinedBanknotes)
                ->authorize(fn (): bool => Gate::allows('create', Payout::class))
                ->visible(function (InstructorRevenueSummary $summary) use ($instructor): bool {
                    if (! $instructor->canReceivePayouts() || ! $instructor->hasPayoutDestination()) {
                        return false;
                    }

                    $available = $summary->calculate($instructor)['available'];

                    return $available !== null && $available !== '0';
                })
                ->modalSubmitActionLabel('Tạo lệnh chi trả')
                ->modalCancelActionLabel('Hủy')
                ->schema(fn (Schema $schema, InstructorRevenueSummary $summary): Schema => CreatePayoutForm::configure($schema, $instructor, $summary))
                ->action(function (Action $action, array $data, ManageInstructorPayouts $payouts) use ($instructor): void {
                    try {
                        $payout = $payouts->create(auth()->user(), $instructor, $data);
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->danger()->send();
                        $action->halt();
                    }

                    Notification::make()->title('Đã tạo lệnh chi trả.')->success()->send();
                    $this->redirect(PayoutResource::getUrl('view', ['record' => $payout]));
                }),
        ];
    }

    private function restrictionAction(bool $block): Action
    {
        $label = $block ? 'Chặn chi trả' : 'Mở lại chi trả';

        return Action::make($block ? 'block_payouts' : 'unblock_payouts')
            ->label($label)
            ->color($block ? 'danger' : 'warning')
            ->authorize('managePayoutRestriction')
            ->visible(fn (User $record): bool => $record->payouts_blocked !== $block)
            ->modalHeading(fn (User $record): string => $label.' cho '.$record->name)
            ->modalDescription($block
                ? 'Giảng viên vẫn đăng nhập được. Hệ thống sẽ chặn tạo và xác nhận lệnh chi, đồng thời giữ nguyên các khoản đang chờ xử lý.'
                : 'Các lệnh vẫn phải đáp ứng điều kiện chi trả. Thao tác này không mở khóa đăng nhập hoặc tự động chuyển tiền.')
            ->modalSubmitActionLabel($label)
            ->schema([
                Textarea::make('reason')->label('Lý do')->trim()->required()->maxLength(1000)
                    ->helperText('Lý do sẽ được lưu trong nhật ký quản trị.'),
            ])
            ->action(function (Action $action, User $record, array $data, UserAccountGovernance $accounts) use ($block): void {
                try {
                    $accounts->setPayoutRestriction(auth()->user(), $record, $block, $data['reason']);
                } catch (InvalidArgumentException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                    $action->halt();
                }

                $record->refresh();
                Notification::make()->title($block ? 'Đã chặn chi trả.' : 'Đã mở lại chi trả.')->success()->send();
            });
    }

    public function infolist(Schema $schema): Schema
    {
        /** @var User $instructor */
        $instructor = $this->getRecord();
        $summary = app(InstructorRevenueSummary::class);
        $balance = $summary->calculate($instructor);

        return $schema->components([
            Section::make('Thông tin giảng viên')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Họ và tên'),
                    TextEntry::make('email')->label('Email'),
                    TextEntry::make('created_at')->label('Ngày đăng ký')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh'),
                    TextEntry::make('payout_restriction')
                        ->label('Trạng thái chi trả')
                        ->state(fn (User $record): string => match (true) {
                            $balance['requires_review'] => 'Cần kiểm tra dữ liệu số dư',
                            ! $record->canReceivePayouts() => 'Đang hạn chế chi trả',
                            $balance['available'] === '0' => 'Đang chờ số dư khả dụng',
                            ! $record->hasPayoutDestination() => 'Chờ giảng viên lưu tài khoản nhận tiền',
                            default => 'Có thể chi trả',
                        })
                        ->badge()
                        ->color(fn (string $state): string => match ($state) {
                            'Có thể chi trả' => 'success',
                            'Đang chờ số dư khả dụng' => 'gray',
                            default => 'warning',
                        }),
                    TextEntry::make('restriction_reason')
                        ->label('Lý do chặn chi trả')
                        ->visible(fn (User $record): bool => $record->payouts_blocked)
                        ->state(fn (User $record): ?string => $record->subjectAuditLogs()
                            ->where('action', 'user.payouts_blocked')->latest('id')->value('reason'))
                        ->placeholder('Chưa ghi nhận lý do.')
                        ->columnSpanFull(),
                ]),
            Section::make('Tài khoản nhận tiền')
                ->columns(3)
                ->schema([
                    TextEntry::make('demo_wallet')->label('Ví demo Learnova')
                        ->visible($summary->environment() === 'sandbox')
                        ->state(fn (): ?string => $instructor->demoWallet?->code)->placeholder('Chưa kích hoạt'),
                    TextEntry::make('bank_name')->label('Ngân hàng nhận')
                        ->state($instructor->payout_account['bank_name'] ?? null)->placeholder('Chưa đăng ký'),
                    TextEntry::make('account_number')->label('Số tài khoản nhận')
                        ->state($instructor->payout_account['account_number'] ?? null)->placeholder('—')->copyable(),
                    TextEntry::make('account_holder')->label('Chủ tài khoản nhận')
                        ->state($instructor->payout_account['account_holder'] ?? null)->placeholder('—'),
                ]),
            Section::make($summary->environment() === 'sandbox' ? 'Số dư thử nghiệm' : 'Số dư')
                ->columns(4)
                ->schema([
                    TextEntry::make('earned')->label('Tổng thu nhập')->state($summary->formatAmount($balance['earned'])),
                    TextEntry::make('paid')->label('Đã chi trả')->state($summary->formatAmount($balance['paid'])),
                    TextEntry::make('pending_payout')->label('Đang giữ cho lệnh chi trả')->state($summary->formatAmount($balance['pending_payout'])),
                    TextEntry::make('available')->label('Số dư khả dụng')->state($summary->formatAmount($balance['available'])),
                ]),
        ]);
    }
}
