<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewInstructor extends ViewRecord
{
    protected static string $resource = InstructorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lockAccount')
                ->label('Khóa tài khoản')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Giảng viên sẽ không thể đăng nhập hoặc chỉnh sửa khóa học.')
                ->visible(fn (User $record): bool => $record->status === 'active')
                ->action(function (User $record): void {
                    $record->update(['status' => 'locked']);
                    Notification::make()
                        ->title('Đã khóa tài khoản giảng viên thành công.')
                        ->success()
                        ->send();
                }),

            Action::make('unlockAccount')
                ->label('Mở khóa tài khoản')
                ->icon('heroicon-o-lock-open')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Các quyền thao tác trên khóa học sẽ được khôi phục ngay lập tức.')
                ->visible(fn (User $record): bool => $record->status === 'locked')
                ->action(function (User $record): void {
                    $record->update(['status' => 'active']);
                    Notification::make()
                        ->title('Mở khóa tài khoản giảng viên thành công.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
