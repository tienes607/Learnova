<?php

namespace App\Filament\Resources\Revenue\Schemas;

use App\Models\DemoWallet;
use App\Models\Payout;
use App\Models\User;
use App\Services\InstructorRevenueSummary;
use App\Services\VnpayGateway;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CreatePayoutForm
{
    public static function configure(Schema $schema, User $instructor, InstructorRevenueSummary $summary): Schema
    {
        $environment = $summary->environment();
        $available = $summary->calculate($instructor)['available'];
        $recipient = $instructor->payout_account;
        $bankAccounts = $recipient !== null ? Payout::sourceAccountOptions($environment) : [];
        $wallet = $environment === 'sandbox' ? $instructor->demoWallet : null;
        $sourceAccounts = [];
        if ($wallet !== null) {
            $sourceAccounts[DemoWallet::PLATFORM] = 'Ví demo Learnova';
        }
        if ($environment === 'sandbox') {
            $sourceAccounts[Payout::VNPAY_SANDBOX] = Payout::METHOD_LABELS[Payout::VNPAY_SANDBOX];
        }

        $useWallet = fn (Get $get): bool => in_array($get('channel_account'), [DemoWallet::PLATFORM, Payout::VNPAY_SANDBOX], true);
        $bankHint = match (true) {
            $bankAccounts === [] => 'Chưa có tài khoản chuyển tiền. Hãy cấu hình tài khoản nguồn cho môi trường này.',
            $environment === 'sandbox' => 'Đây là lệnh thử nghiệm. Chỉ dùng thông tin và biên nhận mô phỏng, không chuyển tiền thật.',
            default => 'Tạo lệnh sẽ giữ số dư. Mở chi tiết và bấm Bắt đầu chuyển khoản trước khi chuyển tại ngân hàng.',
        };

        return $schema->columns(2)->components([
            Hidden::make('request_key')->default(fn (): string => (string) Str::uuid())->required()->rules(['uuid']),
            TextInput::make('amount')
                ->label('Số tiền chi trả (VND)')
                ->inputMode('numeric')
                ->required()
                ->rules(['regex:/^[1-9][0-9]{0,16}$/D'])
                ->helperText('Khả dụng: '.$summary->formatAmount($available))
                ->suffixAction(Action::make('use_available')
                    ->label('Dùng toàn bộ')
                    ->link()
                    ->action(function (TextInput $component) use ($available): void {
                        $component->state($available);
                    })),
            Select::make('channel_account')
                ->label('Tài khoản chuyển tiền')
                ->placeholder('Chọn tài khoản chuyển tiền')
                ->options($sourceAccounts + $bankAccounts)
                ->live()
                ->default($wallet !== null ? DemoWallet::PLATFORM : null)
                ->helperText(fn (Get $get, VnpayGateway $gateway): string => match ($get('channel_account')) {
                    DemoWallet::PLATFORM => 'Chuyển số dư mô phỏng trong Learnova.',
                    Payout::VNPAY_SANDBOX => $gateway->checkoutConfigurationError()
                        ?? 'Thanh toán bằng thẻ test trên VNPAY để ghi có vào ví demo của giảng viên.',
                    default => $bankHint,
                })
                ->required(),
            TextEntry::make('wallet_code')->label('Ví demo nhận tiền')->state($wallet?->code)
                ->placeholder('Ví demo sẽ được tạo khi lập lệnh chi trả.')->visible($useWallet),
            Hidden::make('registration_id')->default($recipient['registration_id'] ?? null)->hidden($useWallet)->required()->rules(['uuid']),
            TextInput::make('bank_name')->label('Ngân hàng nhận')->default($recipient['bank_name'] ?? null)->hidden($useWallet)->disabled()->columnSpanFull(),
            TextInput::make('account_number')->label('Số tài khoản nhận')->default($recipient['account_number'] ?? null)->hidden($useWallet)->disabled(),
            TextInput::make('account_holder')->label('Chủ tài khoản nhận')->default($recipient['account_holder'] ?? null)->hidden($useWallet)->disabled(),
        ]);
    }
}
