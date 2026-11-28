<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lockAccount')
                ->label('Khóa tài khoản')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Học viên sẽ không thể đăng nhập vào hệ thống sau khi bị khóa.')
                ->visible(fn (User $record): bool => $record->status === 'active')
                ->action(function (User $record): void {
                    $record->update(['status' => 'locked']);
                    Notification::make()
                        ->title('Đã khóa tài khoản thành công.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),

            Action::make('unlockAccount')
                ->label('Mở khóa tài khoản')
                ->icon('heroicon-o-lock-open')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Tài khoản sẽ được khôi phục trạng thái hoạt động bình thường.')
                ->visible(fn (User $record): bool => $record->status === 'locked')
                ->action(function (User $record): void {
                    $record->update(['status' => 'active']);
                    Notification::make()
                        ->title('Mở khóa tài khoản học viên thành công.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),

            DeleteAction::make()
                ->label('Xóa học viên')
                ->modalHeading('Xóa học viên')
                ->modalDescription('Hành động này không thể hoàn tác. Học viên có lịch sử đơn hàng sẽ không thể xóa.')
                ->using(function (User $record): void {
                    $hasOrders = $record->orders()->exists();

                    if ($hasOrders) {
                        Notification::make()
                            ->title('Không thể xóa do tài khoản có ràng buộc dữ liệu lịch sử.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $record->delete();
                    Notification::make()
                        ->title('Xóa người dùng thành công.')
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Cập nhật thông tin học viên thành công.';
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }
}
