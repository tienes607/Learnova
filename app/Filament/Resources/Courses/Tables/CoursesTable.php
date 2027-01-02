<?php

namespace App\Filament\Resources\Courses\Tables;

use App\Filament\Support\AccessActions;
use App\Filament\Support\CourseManagementActions;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use App\Services\CourseGovernance;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return self::catalog($table)
            ->actions([
                ActionGroup::make([
                    ViewAction::make()->label('Xem'),
                    EditAction::make()->label('Sửa'),
                    CourseManagementActions::approveAction(),
                    CourseManagementActions::rejectAction(),
                    CourseManagementActions::publishAction(),
                    CourseManagementActions::unpublishAction(),
                    AccessActions::course(true),
                    AccessActions::course(false),
                    CourseManagementActions::deleteAction(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->modalHeading('Xóa các khóa học đã chọn')
                        ->modalDescription('Chỉ những khóa học chưa có học viên ghi danh hoặc đơn hàng mới có thể xóa mềm.')
                        ->before(function (Collection $records, DeleteBulkAction $action): void {
                            $governance = app(CourseGovernance::class);
                            $hasConstraints = $records->contains(
                                fn (Course $record): bool => $governance->hasDeletionConstraints($record)
                            );

                            if ($hasConstraints) {
                                Notification::make()
                                    ->title('Không thể xóa khóa học đã có học viên. Vui lòng Unpublish.')
                                    ->danger()
                                    ->send();

                                $action->cancel();
                            }
                        })
                        ->using(function (Collection $records): void {
                            $actor = auth()->user();

                            if (! $actor instanceof User) {
                                return;
                            }

                            $governance = app(CourseGovernance::class);

                            foreach ($records as $record) {
                                if ($record instanceof Course) {
                                    $governance->softDelete($actor, $record);
                                }
                            }
                        })
                        ->successNotificationTitle('Xóa khóa học thành công.'),
                ]),
            ]);
    }

    public static function catalog(Table $table, bool $showInstructor = true): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('title')
                    ->label('Tên khóa học')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = self::sanitizeSearch($search);

                        if ($term === '') {
                            return trim($search) === '' ? $query : $query->whereRaw('1 = 0');
                        }

                        return $query->whereRaw('LOWER(courses.title) LIKE ?', ['%'.$term.'%']);
                    })
                    ->sortable()
                    ->limit(45)
                    ->description(fn (Course $record): string => $record->slug)
                    ->toggleable(),

                TextColumn::make('instructor.name')
                    ->hidden(! $showInstructor)
                    ->label('Giảng viên')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = self::sanitizeSearch($search);

                        if ($term === '') {
                            return trim($search) === '' ? $query : $query->whereRaw('1 = 0');
                        }

                        return $query->whereHas('instructor', function (Builder $instructorQuery) use ($term): void {
                            $instructorQuery->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%']);
                        });
                    })
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('category.name')
                    ->label('Danh mục')
                    ->sortable()
                    ->placeholder('Chưa phân loại')
                    ->toggleable(),

                TextColumn::make('level')
                    ->label('Cấp độ')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'beginner' => 'Cơ bản',
                        'intermediate' => 'Trung cấp',
                        'advanced' => 'Nâng cao',
                        default => $state ?? 'Chưa rõ',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('price')
                    ->label('Giá')
                    ->money('VND')
                    ->description(fn (Course $record): ?string => $record->sale_price !== null
                        ? 'KM: '.number_format((float) $record->sale_price, 0, ',', '.').' ₫'
                        : null)
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->description(fn (Course $record): ?string => $record->blocked_at ? 'Đã chặn truy cập' : null)
                    ->label('Trạng thái')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'published' => 'success',
                        'unpublished' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Nháp',
                        'published' => 'Đã xuất bản',
                        'unpublished' => 'Đã gỡ',
                        default => $state,
                    })
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('latestSubmission.status')
                    ->label('Kiểm duyệt')
                    ->badge()
                    ->placeholder('Chưa gửi duyệt')
                    ->color(fn (?string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'pending' => 'Chờ duyệt',
                        'approved' => 'Đã duyệt',
                        'rejected' => 'Từ chối',
                        default => 'Chưa gửi duyệt',
                    })
                    ->toggleable(),

                TextColumn::make('enrollments_count')
                    ->label('Học viên')
                    ->counts('enrollments')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái khóa học')
                    ->options([
                        'draft' => 'Nháp',
                        'published' => 'Đã xuất bản',
                        'unpublished' => 'Đã gỡ',
                    ]),

                SelectFilter::make('submission_status')
                    ->label('Trạng thái kiểm duyệt')
                    ->options([
                        'pending' => 'Chờ duyệt',
                        'approved' => 'Đã duyệt',
                        'rejected' => 'Từ chối',
                        'none' => 'Chưa gửi duyệt',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! filled($value)) {
                            return $query;
                        }

                        if ($value === 'none') {
                            return $query->whereDoesntHave('submissions');
                        }

                        if ($value === 'pending') {
                            return $query->whereHas(
                                'submissions',
                                fn (Builder $sub): Builder => $sub->where('status', 'pending'),
                            );
                        }

                        return $query->whereHas(
                            'latestSubmission',
                            fn (Builder $sub): Builder => $sub->where('status', $value),
                        );
                    }),

                SelectFilter::make('category_id')
                    ->label('Danh mục')
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->preload(),

                SelectFilter::make('instructor_id')
                    ->hidden(! $showInstructor)
                    ->label('Giảng viên')
                    ->options(fn (): array => User::query()
                        ->where('role', 'instructor')
                        ->whereNull('deleted_at')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload(),

                SelectFilter::make('level')
                    ->label('Cấp độ')
                    ->options([
                        'beginner' => 'Cơ bản',
                        'intermediate' => 'Trung cấp',
                        'advanced' => 'Nâng cao',
                    ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50, 100])
            ->emptyStateHeading('Không tìm thấy khóa học nào phù hợp.');
    }

    protected static function sanitizeSearch(string $search): string
    {
        $stripped = preg_replace('/[\x00-\x1F\x7F<>;\'"\\\\]/u', '', trim($search)) ?? '';
        $normalized = mb_strtolower(trim($stripped));

        if ($normalized === '') {
            return '';
        }

        $escaped = str_replace(['%', '_'], ['\\%', '\\_'], $normalized);

        if (trim(str_replace(['\\%', '\\_'], '', $escaped)) === '') {
            return '';
        }

        return $escaped;
    }
}
