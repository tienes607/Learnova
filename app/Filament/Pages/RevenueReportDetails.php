<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\RevenueReportMetrics;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class RevenueReportDetails extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.revenue-report-details';

    protected static ?string $slug = 'reports/revenue/details';

    protected static ?string $title = 'Chi tiết doanh thu';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public string $from;

    #[Locked]
    public string $until;

    #[Locked]
    public string $type;

    public static function canAccess(): bool
    {
        return RevenueStats::canAccess();
    }

    public function mount(): void
    {
        $filters = request()->only('from', 'until', 'type');
        abort_if(Validator::make($filters, [
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d H:i:s.u', 'after_or_equal:from'],
            'type' => ['sometimes', 'required', 'in:all,payments,adjustments,refunds'],
        ])->fails(), 404);

        $this->from = $filters['from'];
        $this->until = $filters['until'];
        $this->type = $filters['type'] ?? 'all';
    }

    public function getSubheading(): string
    {
        return 'Từ '.Carbon::parse($this->from)->format('d/m/Y').' đến '.Carbon::parse($this->until)->format('d/m/Y H:i');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('report')
                ->label('Quay lại thống kê')
                ->extraAttributes(['data-panel-back' => true])
                ->url(RevenueStats::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(match ($this->type) {
                'payments' => 'Giao dịch thành công đã xác minh',
                'adjustments' => 'Hoàn tiền và điều chỉnh',
                'refunds' => 'Hoàn tiền ngoài hệ thống',
                default => 'Thanh toán và điều chỉnh trong kỳ',
            })
            ->records(fn (int $page, int $recordsPerPage): LengthAwarePaginator => app(RevenueReportMetrics::class)
                ->detailRows(Carbon::parse($this->from), Carbon::parse($this->until), $this->type)
                ->paginate($recordsPerPage, page: $page)
                ->through(static fn (object $row): array => (array) $row))
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('occurred_at')->label('Thời điểm ghi nhận')->dateTime('d/m/Y H:i'),
                TextColumn::make('kind')->label('Loại')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                    'payment' => 'Thanh toán',
                    'external_refund' => 'Hoàn tiền ngoài hệ thống',
                    'reversal' => 'Đảo điều chỉnh',
                    default => 'Điều chỉnh thủ công',
                }),
                TextColumn::make('order_number')->label('Mã đơn hàng')
                    ->color('primary')
                    ->url(fn (array $record): string => OrderResource::getUrl('view', ['record' => $record['order_id']])),
                TextColumn::make('course_title')->label('Khóa học')->wrap(),
                TextColumn::make('provider_transaction_id')->label('Mã giao dịch')->placeholder('—'),
                TextColumn::make('amount')->label('Số tiền')->money('VND'),
                TextColumn::make('reason')->label('Lý do điều chỉnh / Mã hoàn tiền')->wrap()->placeholder('—')->hidden($this->type === 'payments'),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Không có giao dịch hoặc điều chỉnh phù hợp trong kỳ này.');
    }
}
