<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Resources\Revenue\Schemas\CreatePayoutForm;
use App\Models\Payout;
use App\Models\User;
use App\Services\InstructorRevenueSummary;
use App\Services\ManageInstructorPayouts;
use DomainException;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ViewInstructorBalance extends ViewRecord
{
    protected static string $resource = InstructorBalanceResource::class;

    protected function getHeaderActions(): array
    {
        /** @var User $instructor */
        $instructor = $this->getRecord();

        return [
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

    public function infolist(Schema $schema): Schema
    {
        /** @var User $instructor */
        $instructor = $this->getRecord();
        $summary = app(InstructorRevenueSummary::class);
        $balance = $summary->calculate($instructor);
        $payoutStatus = match (true) {
            $balance['requires_review'] => 'Cần kiểm tra dữ liệu số dư',
            ! $instructor->canReceivePayouts() => 'Đang hạn chế chi trả',
            $balance['available'] === '0' => 'Đang chờ số dư khả dụng',
            ! $instructor->hasPayoutDestination() => 'Chờ giảng viên lưu tài khoản nhận tiền',
            default => 'Có thể chi trả',
        };

        return $schema->components([
            Section::make('Thông tin giảng viên')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Họ và tên'),
                    TextEntry::make('email')->label('Email'),
                    TextEntry::make('created_at')->label('Ngày đăng ký')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh'),
                    TextEntry::make('payout_restriction')
                        ->label('Trạng thái chi trả')
                        ->state($payoutStatus)
                        ->badge()
                        ->color(match ($payoutStatus) {
                            'Có thể chi trả' => 'success',
                            'Đang chờ số dư khả dụng' => 'gray',
                            default => 'warning',
                        }),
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
