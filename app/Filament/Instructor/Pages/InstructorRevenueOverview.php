<?php

namespace App\Filament\Instructor\Pages;

use App\Filament\Instructor\Widgets\InstructorRevenueSummaryWidget;
use App\Models\Course;
use App\Models\Payment;
use App\Models\User;
use App\Services\InstructorPayoutAccount;
use App\Services\InstructorRevenueSummary;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Arr;
use UnitEnum;

class InstructorRevenueOverview extends Dashboard
{
    protected static string $routePath = '/';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Số dư & doanh thu';

    protected static ?string $title = 'Số dư & doanh thu';

    protected ?string $subheading = 'Theo dõi khoản doanh thu được chia, số tiền đã chi trả và số dư đủ điều kiện chi trả.';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static ?int $navigationSort = 1;

    public static function shouldRegisterNavigation(): bool
    {
        if (config('course-basic.enabled') === true && auth()->user()?->can('viewAnyAsInstructor', Course::class)) {
            return false;
        }

        return static::canAccess();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission('payouts.view-own');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('activate_demo_wallet')
                ->label('Kích hoạt ví demo')
                ->visible(fn (): bool => Payment::usesSandbox() && auth()->user()->hasPermission('payouts.receive') && auth()->user()->demoWallet === null)
                ->modalHeading('Kích hoạt ví demo Learnova')
                ->modalDescription('Ví này nhận tiền mô phỏng khi Learnova chi trả doanh thu trong môi trường thử nghiệm.')
                ->requiresConfirmation()
                ->action(function (InstructorPayoutAccount $accounts): void {
                    $user = auth()->user();
                    $user->setRelation('demoWallet', $accounts->activateDemoWallet($user));
                    Notification::make()->success()->title('Đã kích hoạt ví demo.')->send();
                }),
            Action::make('payout_account')
                ->label('Tài khoản nhận tiền')
                ->modalDescription('Tài khoản này sẽ nhận tiền cho các lệnh chi trả được tạo sau khi lưu.')
                ->modalSubmitActionLabel('Lưu tài khoản')
                ->fillForm(fn (): array => Arr::only(auth()->user()->payout_account ?? [], ['bank_name', 'account_number', 'account_holder']))
                ->schema([
                    TextInput::make('bank_name')->label('Ngân hàng nhận')->required()->trim()->maxLength(100),
                    TextInput::make('account_number')->label('Số tài khoản nhận')->inputMode('numeric')->required()->trim()->rules(['regex:/^[0-9]{1,100}$/D']),
                    TextInput::make('account_holder')->label('Tên chủ tài khoản theo ngân hàng')->required()->trim()->maxLength(100),
                ])
                ->action(function (array $data, InstructorPayoutAccount $accounts): void {
                    $accounts->save(auth()->user(), $data);
                    auth()->user()->refresh();
                    Notification::make()->success()->title('Đã lưu tài khoản nhận tiền.')->send();
                }),
        ];
    }

    public function getSubheading(): ?string
    {
        $wallet = Payment::usesSandbox() ? auth()->user()->demoWallet : null;

        return $wallet === null ? $this->subheading
            : 'Ví demo '.$wallet->code.' · Số dư mô phỏng '.app(InstructorRevenueSummary::class)->formatAmount($wallet->balance());
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [InstructorRevenueSummaryWidget::class];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
