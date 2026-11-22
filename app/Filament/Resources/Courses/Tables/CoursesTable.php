<?php

namespace App\Filament\Resources\Courses\Tables;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('title')
                    ->label('Tên khóa học')
                    ->searchable()
                    ->sortable()
                    ->limit(40),

                TextColumn::make('instructor.name')
                    ->label('Giảng viên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('category.name')
                    ->label('Danh mục')
                    ->sortable(),

                TextColumn::make('price')
                    ->label('Giá')
                    ->money('VND')
                    ->sortable(),

                BadgeColumn::make('status')
                    ->label('Trạng thái')
                    ->colors([
                        'secondary' => 'draft',
                        'warning' => 'pending',
                        'info' => 'approved',
                        'success' => 'published',
                        'danger' => fn (string $state): bool => in_array($state, ['unpublished', 'rejected']),
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Nháp',
                        'pending' => 'Chờ duyệt',
                        'approved' => 'Đã duyệt',
                        'published' => 'Đã xuất bản',
                        'unpublished' => 'Đã gỡ',
                        'rejected' => 'Từ chối',
                        default => $state,
                    }),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'draft' => 'Nháp',
                        'pending' => 'Chờ duyệt',
                        'approved' => 'Đã duyệt',
                        'published' => 'Đã xuất bản',
                        'unpublished' => 'Đã gỡ',
                        'rejected' => 'Từ chối',
                    ]),

                SelectFilter::make('category_id')
                    ->label('Danh mục')
                    ->options(fn () => Category::pluck('name', 'id')),

                SelectFilter::make('instructor_id')
                    ->label('Giảng viên')
                    ->options(fn () => User::where('role', 'instructor')->pluck('name', 'id')),
            ])
            ->actions([
                ViewAction::make()->label('Xem'),
                EditAction::make()->label('Sửa'),

                Action::make('approve')
                    ->label('Duyệt')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Duyệt khóa học')
                    ->modalDescription('Khóa học sẽ được chuyển sang trạng thái Đã duyệt.')
                    ->visible(fn (Course $record): bool => $record->status === 'pending')
                    ->action(function (Course $record): void {
                        $record->update(['status' => 'approved']);
                        Notification::make()
                            ->title('Đã duyệt khóa học.')
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label('Từ chối')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Từ chối khóa học')
                    ->form([
                        Textarea::make('reason')
                            ->label('Lý do từ chối')
                            ->required()
                            ->rows(3)
                            ->placeholder('Nhập lý do từ chối để giảng viên chỉnh sửa...'),
                    ])
                    ->visible(fn (Course $record): bool => $record->status === 'pending')
                    ->action(function (Course $record, array $data): void {
                        $record->update(['status' => 'rejected']);

                        // Save rejection reason to latest submission if any
                        $record->submissions()
                            ->where('status', 'pending')
                            ->latest()
                            ->first()
                            ?->update([
                                'status' => 'rejected',
                                'reviewed_by' => auth()->id(),
                                'reviewed_at' => now(),
                                'reason' => $data['reason'],
                            ]);

                        Notification::make()
                            ->title('Từ chối khóa học thành công.')
                            ->success()
                            ->send();
                    }),

                Action::make('publish')
                    ->label('Xuất bản')
                    ->icon('heroicon-o-globe-alt')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Xuất bản khóa học')
                    ->modalDescription('Khóa học sẽ hiển thị công khai trên nền tảng.')
                    ->visible(fn (Course $record): bool => in_array($record->status, ['approved', 'draft', 'unpublished']))
                    ->action(function (Course $record): void {
                        $record->update([
                            'status' => 'published',
                            'published_at' => now(),
                        ]);
                        Notification::make()
                            ->title('Xuất bản khóa học thành công.')
                            ->success()
                            ->send();
                    }),

                Action::make('unpublish')
                    ->label('Gỡ xuất bản')
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Gỡ xuất bản khóa học')
                    ->modalDescription('Khóa học sẽ bị ẩn. Học viên đã mua vẫn có thể truy cập.')
                    ->visible(fn (Course $record): bool => $record->status === 'published')
                    ->action(function (Course $record): void {
                        $record->update(['status' => 'unpublished']);
                        Notification::make()
                            ->title('Gỡ xuất bản khóa học thành công.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->action(function (Collection $records): void {
                            foreach ($records as $record) {
                                $hasEnrollments = $record->enrollments()->count() > 0;
                                if (! $hasEnrollments) {
                                    $record->update(['deleted_at' => now()]);
                                }
                            }
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
