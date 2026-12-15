<?php

namespace App\Filament\Resources\Revenue\Tables;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Models\User;
use App\Services\InstructorRevenueSummary;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InstructorBalancesTable
{
    public const PAYOUT_STATUS_LABELS = [
        'payable' => 'Có thể chi trả',
        'awaiting_balance' => 'Đang chờ số dư khả dụng',
        'awaiting_account' => 'Chờ giảng viên lưu tài khoản nhận tiền',
        'restricted' => 'Đang hạn chế chi trả',
        'requires_review' => 'Cần kiểm tra dữ liệu số dư',
    ];

    public static function configure(Table $table): Table
    {
        $summary = app(InstructorRevenueSummary::class);

        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->reorderableColumns()
            ->columnManagerTriggerAction(fn (Action $action): Action => $action->button()->label('Quản lý cột'))
            ->heading($summary->environment() === 'sandbox' ? 'Số dư thử nghiệm' : 'Số dư giảng viên')
            ->query(fn (): Builder => $summary->withPayoutStatus(InstructorBalanceResource::getEloquentQuery())->with('demoWallet'))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')->label('Họ và tên')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('recipient')->label('Tài khoản nhận tiền')
                    ->state(function (User $record) use ($summary): ?string {
                        $account = $record->payout_account;
                        if ($summary->environment() === 'sandbox' && $record->demoWallet !== null) {
                            return 'Ví demo '.$record->demoWallet->code;
                        }

                        return $account === null ? null : $account['bank_name'].' •••• '.substr($account['account_number'], -4);
                    })
                    ->placeholder('Chưa đăng ký')->toggleable(),
                TextColumn::make('earned')->label('Tổng thu nhập')->toggleable()
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['earned'])),
                TextColumn::make('paid')->label('Đã chi trả')->toggleable()
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['paid'])),
                TextColumn::make('pending_payout')->label('Đang giữ cho chi trả')->toggleable()
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['pending_payout'])),
                TextColumn::make('available')->label('Số dư khả dụng')->toggleable()
                    ->state(fn (User $record): string => $summary->formatAmount($summary->fromBalances($record)['available'])),
                TextColumn::make('payout_restriction')
                    ->label('Trạng thái chi trả')
                    ->toggleable()
                    ->state(fn (User $record): string => self::PAYOUT_STATUS_LABELS[$record->payout_status])
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Có thể chi trả' => 'success',
                        'Đang chờ số dư khả dụng' => 'gray',
                        default => 'warning',
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết'),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->defaultSort('name');
    }
}
