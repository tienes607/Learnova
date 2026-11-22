<?php

namespace App\Filament\Resources\Revenue\Pages;

use App\Filament\Resources\Revenue\InstructorBalanceResource;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewInstructorBalance extends ViewRecord
{
    protected static string $resource = InstructorBalanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create_payout')
                ->label('Tạo lệnh chi trả')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->form(function (): array {
                    /** @var User $instructor */
                    $instructor = $this->record;
                    $totalEarned = (float) RevenueAllocation::where('instructor_id', $instructor->id)->sum('net_instructor_amount');
                    $totalPaid = (float) Payout::where('instructor_id', $instructor->id)->whereIn('status', ['completed', 'confirmed'])->sum('amount');
                    $available = $totalEarned - $totalPaid;

                    return [
                        TextInput::make('amount')
                            ->label('Số tiền chi trả (VND)')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue($available)
                            ->hint('Số dư khả dụng: '.number_format($available, 0, ',', '.').' ₫'),

                        Select::make('method')
                            ->label('Phương thức')
                            ->options([
                                'bank_transfer' => 'Chuyển khoản',
                            ])
                            ->required()
                            ->default('bank_transfer'),

                        TextInput::make('channel_account')
                            ->label('Số tài khoản / Thông tin nhận tiền')
                            ->nullable(),

                        TextInput::make('external_reference')
                            ->label('Mã tham chiếu ngoài')
                            ->nullable(),
                    ];
                })
                ->action(function (array $data): void {
                    /** @var User $instructor */
                    $instructor = $this->record;

                    Payout::create([
                        'instructor_id' => $instructor->id,
                        'currency' => 'VND',
                        'environment' => 'production',
                        'payout_number' => 'PAYOUT-'.time(),
                        'idempotency_key' => uniqid('payout_'),
                        'amount' => $data['amount'],
                        'method' => $data['method'],
                        'channel_account' => $data['channel_account'] ?? null,
                        'external_reference' => $data['external_reference'] ?? null,
                        'status' => 'pending',
                        'created_by' => auth()->id(),
                    ]);

                    Notification::make()
                        ->title('Tạo lệnh chi trả thành công.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        /** @var User $instructor */
        $instructor = $this->record;
        $totalEarned = (float) RevenueAllocation::where('instructor_id', $instructor->id)->sum('net_instructor_amount');
        $totalPaid = (float) Payout::where('instructor_id', $instructor->id)->whereIn('status', ['completed', 'confirmed'])->sum('amount');
        $available = $totalEarned - $totalPaid;

        return $schema->components([
            Section::make('Thông tin Giảng viên')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')
                        ->label('Họ và tên'),

                    TextEntry::make('email')
                        ->label('Email'),

                    TextEntry::make('status')
                        ->label('Trạng thái')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'active' => 'Hoạt động',
                            'locked' => 'Bị khóa',
                            default => $state,
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'active' => 'success',
                            'locked' => 'danger',
                            default => 'secondary',
                        }),

                    TextEntry::make('created_at')
                        ->label('Ngày đăng ký')
                        ->dateTime('d/m/Y H:i'),
                ]),

            Section::make('Thông tin Số dư')
                ->columns(3)
                ->schema([
                    TextEntry::make('total_earned')
                        ->label('Tổng thu nhập')
                        ->state(fn (): string => number_format($totalEarned, 0, ',', '.').' ₫'),

                    TextEntry::make('total_paid')
                        ->label('Đã chi trả')
                        ->state(fn (): string => number_format($totalPaid, 0, ',', '.').' ₫'),

                    TextEntry::make('available_balance')
                        ->label('Số dư khả dụng')
                        ->state(fn (): string => number_format($available, 0, ',', '.').' ₫'),
                ]),
        ]);
    }
}
