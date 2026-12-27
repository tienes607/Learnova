<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Support\CheckVnpayPayoutAction;
use App\Filament\Support\DownloadPayoutEvidenceAction;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\PaymentDisplayStatus;
use App\Filament\Support\ReconciliationCases;
use App\Filament\Support\VnpayPaymentActions;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use UnitEnum;

class ReconciliationCenter extends Page implements HasTable
{
    use HasTableWidthToggle;
    use InteractsWithTable;

    protected string $view = 'filament.pages.reconciliation-center';

    protected static ?string $title = 'Trung tâm đối soát';

    protected static string|UnitEnum|null $navigationGroup = 'Tài chính';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 5;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public string $group;

    /** @var array<string, Builder>|null */
    private ?array $queries = null;

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Order::class) || Gate::allows('viewAny', Payout::class);
    }

    public function mount(): void
    {
        $group = request()->query('group', array_key_first($this->queries()));
        abort_unless(is_string($group) && isset(ReconciliationCases::GROUPS[$group]), 404);
        abort_unless(isset($this->queries()[$group]), 403);
        $this->group = $group;
    }

    /** @return array<string, Builder> */
    private function queries(): array
    {
        return $this->queries ??= ReconciliationCases::queries();
    }

    /** @return array{groups: array, description: string, environment: string} */
    protected function getViewData(): array
    {
        $groups = [];
        foreach (ReconciliationCases::GROUPS as $key => [$label]) {
            if (isset($this->queries()[$key])) {
                $groups[$key] = [
                    'label' => $label,
                    'count' => $this->queries()[$key]->count(),
                    'url' => static::getUrl(['group' => $key]),
                ];
            }
        }

        return [
            'groups' => $groups,
            'description' => ReconciliationCases::GROUPS[$this->group][1],
            'environment' => Payment::usesSandbox() ? 'Thử nghiệm' : 'Thực tế',
        ];
    }

    public function table(Table $table): Table
    {
        $query = $this->queries()[$this->group] ?? abort(403);
        $payouts = $query->getModel() instanceof Payout;
        $table->stackedOnMobile()->extraAttributes(['class' => 'responsive-record-table'])
            ->defaultSort(in_array($this->group, ['resolved', 'payout_history'], true) ? 'updated_at' : 'created_at', 'desc')
            ->emptyStateHeading('Không có giao dịch phù hợp')
            ->paginationPageOptions([10, 25, 50]);

        if ($payouts) {
            return $table->query((clone $query)->with('instructor:id,name'))
                ->columns([
                    TextColumn::make('payout_number')->label('Mã lệnh')->searchable()->copyable()
                        ->description(fn (Payout $record): string => Payout::METHOD_LABELS[$record->method]),
                    TextColumn::make('instructor.name')->label('Giảng viên')->searchable(),
                    TextColumn::make('amount')->label('Số tiền')->money('VND')->sortable(),
                    TextColumn::make('status')->label('Trạng thái')->badge()
                        ->formatStateUsing(fn (string $state): string => Payout::STATUS_LABELS[$state])
                        ->color(fn (Payout $record): string => $record->statusColor()),
                    TextColumn::make('external_reference')->label('Mã giao dịch')->searchable()->placeholder('Chưa có'),
                    TextColumn::make('created_at')->label('Tạo lúc')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
                ])->recordActions([
                    $this->evidenceAction(),
                    CheckVnpayPayoutAction::make(),
                    DownloadPayoutEvidenceAction::make(),
                    Action::make('view_payout')->label('Mở lệnh')
                        ->url(fn (Payout $record): string => PayoutResource::getUrl('view', ['record' => $record])),
                ]);
        }

        return $table->query(VnpayPaymentActions::withContext(clone $query))
            ->columns([
                TextColumn::make('order.order_number')->label('Mã đơn')->searchable()->copyable()
                    ->description(fn (Payment $record): string => $record->order->statusLabel())
                    ->url(fn (Payment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id])),
                TextColumn::make('provider_order_id')->label('Mã đơn VNPAY')->searchable()->copyable(),
                TextColumn::make('provider_transaction_id')->label('Mã giao dịch')->searchable()->placeholder('Chưa có'),
                TextColumn::make('amount')->label('Số tiền')->money('VND')->sortable(),
                TextColumn::make('status')->label('Thanh toán')->badge()
                    ->state(fn (Payment $record): PaymentDisplayStatus => PaymentDisplayStatus::forPayment($record, $record->order->settled_payment_id)),
                TextColumn::make('created_at')->label('Tạo lúc')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
                TextColumn::make('reconciled_at')->label('Đối soát lúc')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')
                    ->state(fn (Payment $record): ?CarbonInterface => $record->reconciled_at ?? $record->verified_at)
                    ->visible($this->group === 'resolved'),
            ])->recordActions([$this->evidenceAction(), ...VnpayPaymentActions::make()]);
    }

    private function evidenceAction(): Action
    {
        return Action::make('evidence')
            ->label('Lịch sử và chứng từ')
            ->color('gray')
            ->modalHeading(fn (Payment|Payout $record): string => $record instanceof Payment
                ? 'Đơn '.$record->order->order_number : 'Lệnh '.$record->payout_number)
            ->modalSubmitAction(false)->modalCancelActionLabel('Đóng')
            ->modalContent(function (Payment|Payout $record): View {
                $payment = $record instanceof Payment;
                Gate::authorize('view', $payment ? $record->order : $record);
                abort_unless($record->environment === Payment::revenueEnvironment(), 403);

                return view('filament.components.reconciliation-evidence', [
                    'record' => $record,
                    'payment' => $payment,
                    'notifications' => $record->notifications()
                        ->where('environment', $record->environment)
                        ->latest('received_at')->latest('id')->limit(50)
                        ->get(['id', 'received_at', 'source', 'verification_status', 'processing_status']),
                    'events' => $record->auditLogs()->with('actor:id,name')->latest('occurred_at')->latest('id')->limit(50)
                        ->get(['actor_id', 'occurred_at', 'action', 'reason']),
                ]);
            });
    }
}
