<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewCourse extends ViewRecord
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Chỉnh sửa'),

            Action::make('approve')
                ->label('Duyệt khóa học')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Khóa học sẽ chuyển sang trạng thái Đã duyệt và sẵn sàng xuất bản.')
                ->visible(fn (Course $record): bool => $record->status === 'pending')
                ->action(function (Course $record): void {
                    $record->update(['status' => 'approved']);

                    $record->submissions()
                        ->where('status', 'pending')
                        ->latest()
                        ->first()
                        ?->update([
                            'status' => 'approved',
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                        ]);

                    Notification::make()
                        ->title('Đã duyệt khóa học.')
                        ->success()
                        ->send();
                }),

            Action::make('reject')
                ->label('Từ chối')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->form([
                    Textarea::make('reason')
                        ->label('Lý do từ chối')
                        ->required()
                        ->rows(4)
                        ->placeholder('Vui lòng nhập lý do từ chối để giảng viên chỉnh sửa...'),
                ])
                ->visible(fn (Course $record): bool => $record->status === 'pending')
                ->action(function (Course $record, array $data): void {
                    $record->update(['status' => 'rejected']);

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
                ->modalDescription('Khóa học sẽ hiển thị công khai và học viên có thể tìm thấy và mua.')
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
                ->modalDescription('Khóa học sẽ bị ẩn khỏi cửa hàng. Học viên đã mua vẫn có thể truy cập.')
                ->visible(fn (Course $record): bool => $record->status === 'published')
                ->action(function (Course $record): void {
                    $record->update(['status' => 'unpublished']);
                    Notification::make()
                        ->title('Gỡ xuất bản khóa học thành công.')
                        ->success()
                        ->send();
                }),

            DeleteAction::make()
                ->label('Xóa')
                ->before(function (Course $record, DeleteAction $action): void {
                    $hasEnrollments = $record->enrollments()->count() > 0;
                    if ($hasEnrollments) {
                        Notification::make()
                            ->title('Không thể xóa khóa học đã có học viên. Vui lòng Unpublish.')
                            ->danger()
                            ->send();
                        $action->cancel();
                    }
                })
                ->using(fn (Course $record) => $record->update(['deleted_at' => now()])),
        ];
    }
}
