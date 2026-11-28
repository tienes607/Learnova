<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditInstructor extends EditRecord
{
    protected static string $resource = InstructorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Xem'),

            Action::make('lockAccount')
                ->label('Khóa tài khoản')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Khóa tài khoản giảng viên')
                ->modalDescription('Giảng viên sẽ không thể đăng nhập hoặc chỉnh sửa khóa học.')
                ->modalSubmitActionLabel('Khóa tài khoản')
                ->visible(fn (User $record): bool => $record->status === 'active')
                ->action(function (User $record): void {
                    $record->update(['status' => 'locked']);
                    Notification::make()
                        ->title('Đã khóa tài khoản giảng viên thành công.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),

            Action::make('unlockAccount')
                ->label('Mở khóa tài khoản')
                ->icon('heroicon-o-lock-open')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Mở khóa tài khoản giảng viên')
                ->modalDescription('Các quyền thao tác trên khóa học sẽ được khôi phục ngay lập tức.')
                ->modalSubmitActionLabel('Mở khóa')
                ->visible(fn (User $record): bool => $record->status === 'locked')
                ->action(function (User $record): void {
                    $record->update(['status' => 'active']);
                    Notification::make()
                        ->title('Mở khóa tài khoản giảng viên thành công.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),

            DeleteAction::make()
                ->label('Xóa giảng viên')
                ->modalHeading('Xóa giảng viên')
                ->modalDescription('Hành động này không thể hoàn tác. Giảng viên có khóa học đang hoạt động sẽ không thể xóa.')
                ->before(function (User $record, DeleteAction $action): void {
                    $hasActiveCourses = $record->taughtCourses()
                        ->whereNull('deleted_at')
                        ->where('status', 'published')
                        ->exists();

                    if ($hasActiveCourses) {
                        Notification::make()
                            ->title('Không thể xóa giảng viên đang có khóa học hoạt động.')
                            ->danger()
                            ->send();

                        $action->cancel();
                    }
                })
                ->successNotificationTitle('Xóa giảng viên thành công.'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Cập nhật thông tin giảng viên thành công.';
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }
}
