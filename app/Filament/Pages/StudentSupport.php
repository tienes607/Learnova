<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\UserAccountActions;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\User;
use App\Services\EnrollmentProgress;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

class StudentSupport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Trung tâm hỗ trợ học viên';

    protected static string|UnitEnum|null $navigationGroup = 'Người dùng';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    public static function canAccess(): bool
    {
        return UserResource::canViewAny() && OrderResource::canViewAny() && EnrollmentStats::canAccess();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        abort_unless(self::canAccess(), 403);

        return $table->query(UserResource::getEloquentQuery()->withCount(['enrollments', 'orders']))
            ->stackedOnMobile()->extraAttributes(['class' => 'responsive-record-table'])
            ->searchPlaceholder('Tên, email, mã đơn hoặc mã giao dịch')
            ->columns([
                TextColumn::make('name')->label('Học viên')->description(fn (User $record): string => $record->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $users): Builder => $users->whereLike('name', "%{$search}%")
                            ->orWhereLike('email', "%{$search}%")
                            ->orWhereHas('orders', fn (Builder $orders): Builder => $orders->where('order_number', $search)
                                ->orWhereHas('payments', fn (Builder $payments): Builder => $payments
                                    ->where('provider_transaction_id', $search)->orWhere('provider_order_id', $search))))),
                TextColumn::make('status')->label('Tài khoản')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'locked' ? 'Đã khóa' : 'Hoạt động')
                    ->color(fn (User $record): string => $record->isLocked() ? 'danger' : 'success'),
                TextColumn::make('orders_count')->label('Đơn hàng')->sortable(),
                TextColumn::make('enrollments_count')->label('Ghi danh')->sortable(),
            ])
            ->defaultSort('id', 'desc')->recordAction('view')
            ->recordActions([
                ViewAction::make()->label('Tra cứu')->modalWidth(Width::FiveExtraLarge)
                    ->modalHeading(fn (User $record): string => $record->name.' · '.$record->email)
                    ->schema([$this->orders(), $this->enrollments()]),
                Action::make('profile')->label('Hồ sơ')->url(fn (User $record): string => UserResource::getUrl('view', ['record' => $record])),
                UserAccountActions::lockAction(name: 'lockAccount'),
                UserAccountActions::unlockAction(name: 'unlockAccount'),
            ]);
    }

    private function orders(): Section
    {
        return Section::make('Đơn hàng và thanh toán')->description('10 đơn gần nhất · Chọn mã đơn để kiểm tra các lần thanh toán.')
            ->headerActions([
                Action::make('allOrders')->label('Tất cả đơn')->url(fn (User $record): string => OrderResource::getUrl('index', ['search' => $record->email])),
            ])->schema([
                RepeatableEntry::make('orders')->hiddenLabel()->columns(3)
                    ->state(fn (User $record): Collection => $record->orders()
                        ->with(['latestPayment', 'settledPayment', 'reconciliationPayment'])->latest('id')->limit(10)->get())
                    ->schema([
                        TextEntry::make('order_number')->label('Mã đơn')->color('primary')
                            ->url(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])),
                        TextEntry::make('course_title')->label('Khóa học'),
                        TextEntry::make('amount')->label('Số tiền')->money('VND'),
                        TextEntry::make('orderState')->label('Đơn hàng')->state(fn (Order $record): string => $record->statusLabel()),
                        TextEntry::make('paymentState')->label('Thanh toán')->state(fn (Order $record): string => $record->paymentStatusLabel()),
                        TextEntry::make('transaction')->label('Mã giao dịch')->placeholder('—')
                            ->state(fn (Order $record): ?string => ($record->settledPayment ?? $record->latestPayment)?->provider_transaction_id),
                    ])->placeholder('Chưa có đơn hàng.'),
            ]);
    }

    private function enrollments(): Section
    {
        return Section::make('Quyền học và tiến độ')->description('10 ghi danh gần nhất · Tiến độ theo giáo trình hiện hành.')
            ->headerActions([
                Action::make('manageAccess')->label('Quản lý quyền học')->url(fn (User $record): string => EnrollmentStats::getUrl(['filters' => ['learner' => ['value' => $record->id]]])),
            ])->schema([
                RepeatableEntry::make('enrollments')->hiddenLabel()->columns(3)
                    ->state(fn (User $record): Collection => $record->enrollments()
                        ->with(['course.publishedRevision', 'grant', 'progress'])->latest('id')->limit(10)->get())
                    ->schema([
                        TextEntry::make('course.title')->label('Khóa học')->placeholder('Đã xóa'),
                        TextEntry::make('access')->label('Quyền học')->badge()->state(fn (Enrollment $record): string => match (true) {
                            ! $record->grant => 'Chưa cấp',
                            $record->grant->revoked_at !== null => 'Đã thu hồi',
                            ! $record->course || $record->course->blocked_at !== null => 'Khóa học bị chặn',
                            default => 'Đã cấp',
                        }),
                        TextEntry::make('summary')->label('Tiến độ')
                            ->state(fn (Enrollment $record): string => (new EnrollmentProgress($record, current: true))->summary()),
                    ])->placeholder('Chưa có ghi danh.'),
            ]);
    }
}
