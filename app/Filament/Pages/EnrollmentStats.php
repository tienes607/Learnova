<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\AccessActions;
use App\Filament\Support\HasTableWidthToggle;
use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\User;
use App\Services\EnrollmentProgress;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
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
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Livewire\Attributes\Url;
use UnitEnum;

class EnrollmentStats extends Page implements HasTable
{
    use HasTableWidthToggle;
    use InteractsWithTable;

    private const ACCESS = ['active' => 'Đã cấp quyền', 'revoked' => 'Đã thu hồi', 'missing' => 'Chưa cấp quyền'];

    protected Width|string|null $maxContentWidth = Width::Full;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $slug = 'reports/enrollments';

    protected static ?string $title = 'Tất cả ghi danh';

    protected static string|UnitEnum|null $navigationGroup = 'Khóa học';

    protected static ?int $navigationSort = 5;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('reports.view') ?? false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->extraAttributes(['class' => 'responsive-record-table'])
            ->query(Enrollment::query()->with([
                'learner' => fn (BelongsTo $user) => $user->withTrashed()->select('id', 'name', 'email'),
                'course' => fn (BelongsTo $course) => $course->withTrashed()->select('id', 'title', 'published_revision_id'),
                'course.publishedRevision:id,course_id,version_no,title,content_snapshot',
                'grant.grantedRevision:id,course_id,version_no,title,content_snapshot',
                'progress:id,enrollment_id,lesson_id,is_completed,completed_revision_id,completed_at,last_revision_id,last_accessed_at',
            ]))
            ->columns([
                TextColumn::make('id')->label('Mã')->sortable(),
                TextColumn::make('learner.name')->label('Học viên')
                    ->description(fn (Enrollment $record): string => $record->learner->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('learner', fn (Builder $user): Builder => $user->withTrashed()
                            ->where(fn (Builder $user): Builder => $user->whereLike('name', "%{$search}%")
                                ->orWhereLike('email', "%{$search}%")))),
                TextColumn::make('course.title')->label('Khóa học')->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('course', fn (Builder $course): Builder => $course->withTrashed()->whereLike('title', "%{$search}%"))),
                TextColumn::make('enrolled_at')->label('Ngày ghi danh')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('grant.source')->label('Nguồn cấp')
                    ->formatStateUsing(fn (string $state): string => EnrollmentGrant::SOURCE_LABELS[$state])->placeholder('—'),
                TextColumn::make('access')->label('Quyền học')->badge()
                    ->state($this->accessLabel(...))
                    ->color(fn (Enrollment $record): string => $record->grant?->revoked_at ? 'danger' : ($record->grant ? 'success' : 'gray')),
                TextColumn::make('completion')->label('Tiến độ')
                    ->state($this->progressSummary(...))->placeholder('—'),
            ])
            ->searchPlaceholder('Tìm tên, email học viên hoặc khóa học')
            ->filters([
                SelectFilter::make('course')->label('Khóa học')
                    ->relationship('course', 'title', fn (Builder $query): Builder => $query->withTrashed()->has('enrollments'))
                    ->searchable()->preload(),
                SelectFilter::make('learner')->label('Học viên')
                    ->relationship('learner', 'name', fn (Builder $query): Builder => $query->withTrashed()
                        ->select('id', 'name', 'email')->has('enrollments'))
                    ->getOptionLabelFromRecordUsing(fn (User $record): string => "{$record->name} · {$record->email}")
                    ->searchable(['name', 'email']),
                SelectFilter::make('source')->label('Nguồn cấp')->options(EnrollmentGrant::SOURCE_LABELS)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereRelation('grant', 'source', $data['value']) : $query),
                SelectFilter::make('access')->label('Quyền học')->options(self::ACCESS)
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'active' => $query->whereRelation('grant', 'revoked_at', null),
                        'revoked' => $query->whereHas('grant', fn (Builder $grant): Builder => $grant->whereNotNull('revoked_at')),
                        'missing' => $query->doesntHave('grant'),
                        default => $query,
                    }),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['md' => 2, 'xl' => 4])
            ->deferFilters(false)
            ->recordActions([$this->detailsAction(), AccessActions::enrollment(true), AccessActions::enrollment(false)])
            ->recordAction('view')
            ->defaultSort('enrolled_at', 'desc')
            ->paginationPageOptions([10, 25, 50])
            ->emptyStateHeading('Không tìm thấy lượt ghi danh');
    }

    private function accessLabel(Enrollment $record): string
    {
        return match (true) {
            ! $record->grant => self::ACCESS['missing'],
            $record->grant->revoked_at !== null => self::ACCESS['revoked'],
            default => self::ACCESS['active'],
        };
    }

    private function progressSummary(Enrollment $record): ?string
    {
        return $record->grant ? (new EnrollmentProgress($record, current: true))->summary() : null;
    }

    private function detailsAction(): ViewAction
    {
        return ViewAction::make()
            ->label('Xem chi tiết')
            ->modalHeading(fn (Enrollment $record): string => "Chi tiết ghi danh #{$record->id}")
            ->modalWidth(Width::FourExtraLarge)
            ->modalCancelActionLabel('Đóng')
            ->schema([
                Section::make('Thông tin ghi danh')->columns(2)->schema([
                    TextEntry::make('learner.name')->label('Học viên'),
                    TextEntry::make('learner.email')->label('Email'),
                    TextEntry::make('course.title')->label('Khóa học'),
                    TextEntry::make('enrolled_at')->label('Ngày ghi danh')->dateTime('d/m/Y H:i'),
                    TextEntry::make('grant.source')->label('Nguồn cấp')->placeholder('—')
                        ->formatStateUsing(fn (string $state): string => EnrollmentGrant::SOURCE_LABELS[$state]),
                    TextEntry::make('access')->label('Quyền học')->state($this->accessLabel(...)),
                    TextEntry::make('grant.grantedRevision.title')->label('Nội dung được cấp')->placeholder('—'),
                    TextEntry::make('grant.grantedRevision.version_no')->label('Phiên bản')->placeholder('—'),
                    TextEntry::make('granted_progress')->label('Tiến độ theo bản đã cấp')
                        ->visible(fn (Enrollment $record): bool => $record->grant !== null
                            && $record->grant->granted_revision_id !== $record->course?->published_revision_id)
                        ->state(fn (Enrollment $record): string => (new EnrollmentProgress($record))->summary()),
                    TextEntry::make('grant.granted_at')->label('Ngày cấp quyền')->dateTime('d/m/Y H:i')->placeholder('—'),
                    TextEntry::make('started_at')->label('Bắt đầu học')->dateTime('d/m/Y H:i')->placeholder('Chưa bắt đầu'),
                ]),
                Section::make('Thu hồi quyền học')
                    ->visible(fn (Enrollment $record): bool => $record->grant?->revoked_at !== null)
                    ->columns(2)->schema([
                        TextEntry::make('grant.revoked_at')->label('Thời điểm')->dateTime('d/m/Y H:i'),
                        TextEntry::make('grant.revoker.name')->label('Người thu hồi')->placeholder('Tài khoản đã xóa'),
                        TextEntry::make('grant.revocation_reason')->label('Lý do')->columnSpanFull(),
                    ]),
                Section::make('Thanh toán')
                    ->visible(fn (Enrollment $record): bool => $record->grant?->payment_id !== null && OrderResource::canViewAny())
                    ->columns(2)->schema([
                        TextEntry::make('grant.payment.order.order_number')->label('Mã đơn hàng')->color('primary')
                            ->url(fn (Enrollment $record): string => OrderResource::getUrl('view', ['record' => $record->grant->payment->order_id])),
                        TextEntry::make('payment_status')->label('Trạng thái thanh toán')->badge()
                            ->state(fn (Enrollment $record): PaymentDisplayStatus => PaymentDisplayStatus::forPayment(
                                $record->grant->payment, $record->grant->payment->order->settled_payment_id
                            )),
                        TextEntry::make('grant.payment.provider_transaction_id')->label('Mã giao dịch')->placeholder('Chưa có mã'),
                        TextEntry::make('grant.payment.amount')->label('Số tiền')->money('VND'),
                    ]),
                Section::make('Tiến độ học tập · bản công khai hiện hành')
                    ->visible(fn (Enrollment $record): bool => $record->grant !== null)
                    ->description($this->progressSummary(...))
                    ->schema([
                        RepeatableEntry::make('lessons')->hiddenLabel()
                            ->state(fn (Enrollment $record): array => (new EnrollmentProgress($record, current: true))->lessons->values()->all())
                            ->table([
                                TableColumn::make('Bài học'),
                                TableColumn::make('Trạng thái'),
                                TableColumn::make('Truy cập gần nhất'),
                                TableColumn::make('Hoàn thành lúc'),
                            ])
                            ->schema([
                                TextEntry::make('title'),
                                TextEntry::make('status'),
                                TextEntry::make('last_accessed_at')->dateTime('d/m/Y H:i')->placeholder('—'),
                                TextEntry::make('completed_at')->dateTime('d/m/Y H:i')->placeholder('—'),
                            ]),
                    ]),
            ]);
    }
}
