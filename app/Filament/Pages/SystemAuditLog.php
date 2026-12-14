<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use UnitEnum;

class SystemAuditLog extends Page implements HasTable
{
    use InteractsWithTable;

    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    private const SUBJECT_LABELS = [
        'subject_user_id' => 'Tài khoản',
        'category_id' => 'Danh mục',
        'course_id' => 'Khóa học',
        'revision_id' => 'Phiên bản khóa học',
        'submission_id' => 'Yêu cầu duyệt',
        'order_id' => 'Đơn hàng',
        'payment_id' => 'Thanh toán',
        'notification_id' => 'Thông báo thanh toán',
        'enrollment_id' => 'Ghi danh',
        'grant_id' => 'Quyền truy cập khóa học',
        'lesson_id' => 'Bài học',
        'review_id' => 'Đánh giá',
        'report_id' => 'Báo cáo đánh giá',
        'policy_id' => 'Chính sách chia doanh thu',
        'allocation_id' => 'Khoản chia doanh thu',
        'adjustment_id' => 'Điều chỉnh tài chính',
        'payout_id' => 'Lệnh chi trả',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $slug = 'system-audit-log';

    protected static ?string $title = 'Nhật ký hoạt động';

    protected static string|UnitEnum|null $navigationGroup = 'Hệ thống';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission('reports.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->auditLogQuery())
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Thời điểm')
                    ->dateTime('d/m/Y H:i:s', timezone: self::TIMEZONE)
                    ->sortable(),
                TextColumn::make('action')
                    ->label('Hành động')
                    ->badge()
                    ->color('gray')
                    ->searchable(),
                TextColumn::make('actor_name')
                    ->label('Người thực hiện')
                    ->state($this->actorName(...))
                    ->description(fn (AuditLog $record): ?string => $record->actor?->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('actor', fn (Builder $actor): Builder => $actor->withTrashed()
                            ->where(fn (Builder $query): Builder => $query
                                ->whereLike('name', "%{$search}%")
                                ->orWhereLike('email', "%{$search}%")))),
                TextColumn::make('subjects')
                    ->label('Đối tượng')
                    ->state($this->subjects(...))
                    ->listWithLineBreaks()
                    ->limitList(2)
                    ->wrap(),
            ])
            ->searchPlaceholder('Tìm hành động, tên hoặc email')
            ->filters([
                SelectFilter::make('action')
                    ->label('Hành động')
                    ->placeholder('Tất cả hành động')
                    ->options(fn (): array => AuditLog::query()
                        ->distinct()
                        ->orderBy('action')
                        ->pluck('action', 'action')
                        ->all())
                    ->searchable(),
                $this->actorFilter(),
                SelectFilter::make('subject_type')
                    ->label('Loại đối tượng')
                    ->placeholder('Tất cả đối tượng')
                    ->options(self::SUBJECT_LABELS)
                    ->searchable()
                    ->query(function (Builder $query, array $data): Builder {
                        $column = $data['value'] ?? null;

                        return is_string($column) && isset(self::SUBJECT_LABELS[$column])
                            ? $query->whereNotNull($column)
                            : $query;
                    }),
                $this->dateFilter(),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['md' => 3, '2xl' => 5])
            ->deferFilters(false)
            ->recordActions([$this->viewEventAction()])
            ->recordAction('view')
            ->defaultSort('occurred_at', 'desc')
            ->paginationPageOptions([10, 25, 50])
            ->emptyStateHeading('Không tìm thấy hoạt động')
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList);
    }

    /** @return Builder<AuditLog> */
    private function auditLogQuery(): Builder
    {
        return AuditLog::query()
            ->select([
                'id',
                'actor_id',
                'action',
                'correlation_key',
                'from_status',
                'to_status',
                'reason',
                'occurred_at',
                ...array_keys(self::SUBJECT_LABELS),
            ])
            ->with([
                'actor' => fn (BelongsTo $actor) => $actor->withTrashed()->select('id', 'name', 'email'),
                'subjectUser' => fn (BelongsTo $user) => $user->withTrashed()->select('id', 'name'),
                'course' => fn (BelongsTo $course) => $course->withTrashed()->select('id', 'title'),
                'category:id,name',
            ]);
    }

    private function actorFilter(): SelectFilter
    {
        return SelectFilter::make('actor')
            ->label('Người thực hiện')
            ->placeholder('Tất cả người thực hiện')
            ->relationship(
                'actor',
                'name',
                fn (Builder $query): Builder => $query->withTrashed()
                    ->select('id', 'name', 'email')
                    ->has('performedAuditLogs')
                    ->orderBy('name'),
                hasEmptyOption: true,
            )
            ->emptyRelationshipOptionLabel('Hệ thống')
            ->getOptionLabelFromRecordUsing(fn (User $record): string => "{$record->name} · {$record->email}")
            ->searchable(['name', 'email'])
            ->preload()
            ->query(function (Builder $query, array $data): Builder {
                $actor = $data['value'] ?? null;

                // Deleted accounts still have an actor ID, even when the default relationship is empty.
                if ($actor === '__empty') {
                    return $query->whereNull('actor_id');
                }

                return filled($actor) ? $query->where('actor_id', $actor) : $query;
            });
    }

    private function dateFilter(): Filter
    {
        return Filter::make('occurred_at')
            ->label('Khoảng thời gian')
            ->schema([
                DatePicker::make('from')->label('Từ ngày'),
                DatePicker::make('until')->label('Đến ngày'),
            ])
            ->columns(2)
            ->columnSpan(['md' => 2])
            ->query(function (Builder $query, array $data): Builder {
                $from = $this->filterDate($data['from'] ?? null);
                $until = $this->filterDate($data['until'] ?? null);

                return $query
                    ->when($from, fn (Builder $query): Builder => $query->where('occurred_at', '>=', $from->utc()))
                    ->when($until, fn (Builder $query): Builder => $query->where('occurred_at', '<', $until->addDay()->utc()));
            })
            ->indicateUsing(function (array $data): array {
                $indicators = [];

                foreach (['from' => 'Từ', 'until' => 'Đến'] as $field => $label) {
                    $date = $this->filterDate($data[$field] ?? null);

                    if ($date !== null) {
                        $indicators[] = Indicator::make($label.' '.$date->format('d/m/Y'))->removeField($field);
                    }
                }

                return $indicators;
            });
    }

    private function filterDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || Validator::make(['date' => $value], ['date' => 'required|date_format:Y-m-d'])->fails()) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE);
    }

    private function viewEventAction(): ViewAction
    {
        return ViewAction::make()
            ->label('Xem chi tiết')
            ->modalHeading('Chi tiết hoạt động')
            ->modalCancelActionLabel('Đóng')
            ->schema([
                TextEntry::make('id')->label('Mã nhật ký'),
                TextEntry::make('occurred_at')->label('Thời điểm')->dateTime('d/m/Y H:i:s', timezone: self::TIMEZONE),
                TextEntry::make('action')->label('Hành động'),
                TextEntry::make('actor_name')->label('Người thực hiện')->state($this->actorName(...)),
                TextEntry::make('subjects')->label('Đối tượng')->state($this->subjects(...))->listWithLineBreaks()->columnSpanFull(),
                TextEntry::make('from_status')->label('Trạng thái trước')->placeholder('—'),
                TextEntry::make('to_status')->label('Trạng thái sau')->placeholder('—'),
                TextEntry::make('reason')->label('Lý do')->placeholder('—')->columnSpanFull(),
                TextEntry::make('correlation_key')
                    ->label('Mã liên kết')
                    ->visible(fn (AuditLog $record): bool => filled($record->correlation_key))
                    ->columnSpanFull(),
            ]);
    }

    private function actorName(AuditLog $record): string
    {
        return $record->actor?->name ?? ($record->actor_id === null ? 'Hệ thống' : "Tài khoản #{$record->actor_id}");
    }

    /** @return list<string> */
    private function subjects(AuditLog $record): array
    {
        $subjects = [];

        foreach (self::SUBJECT_LABELS as $column => $label) {
            $id = $record->getAttribute($column);

            if ($id === null) {
                continue;
            }

            $name = match ($column) {
                'subject_user_id' => $record->subjectUser?->name,
                'category_id' => $record->category?->name,
                'course_id' => $record->course?->title,
                default => null,
            };

            $subjects[] = filled($name) ? "{$label} #{$id} · {$name}" : "{$label} #{$id}";
        }

        return $subjects;
    }
}
