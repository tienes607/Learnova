<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Group::make([
                Section::make('Thông tin tài khoản')
                    ->columns(3)
                    ->schema([
                        ImageEntry::make('avatar')
                            ->label('Ảnh đại diện')
                            ->circular()
                            ->defaultImageUrl(fn (User $record): string => 'https://ui-avatars.com/api/?name='.urlencode($record->name).'&color=7F9CF5&background=EBF4FF')
                            ->columnSpan(1),

                        Group::make([
                            TextEntry::make('name')
                                ->label('Họ và tên'),

                            TextEntry::make('email')
                                ->label('Email')
                                ->copyable(),

                            TextEntry::make('phone')
                                ->label('Số điện thoại')
                                ->placeholder('Chưa cập nhật'),

                            TextEntry::make('email_verified_at')
                                ->label('Xác thực email')
                                ->dateTime('d/m/Y H:i')
                                ->placeholder('Chưa xác thực'),
                        ])->columnSpan(2)->columns(2),
                    ]),

                Section::make('Thời gian')
                    ->columns(2)
                    ->collapsed()
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Ngày tạo tài khoản')
                            ->dateTime('d/m/Y H:i:s'),

                        TextEntry::make('updated_at')
                            ->label('Cập nhật lần cuối')
                            ->dateTime('d/m/Y H:i:s'),
                    ]),
            ])->columnSpan(1),

            Group::make([
                Section::make('Phân quyền & Trạng thái')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('role')
                            ->label('Vai trò')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'admin' => 'danger',
                                'instructor' => 'warning',
                                'student' => 'success',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'admin' => 'Quản trị viên',
                                'instructor' => 'Giảng viên',
                                'student' => 'Học viên',
                                default => $state,
                            }),

                        TextEntry::make('status')
                            ->label('Trạng thái tài khoản')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'active' => 'success',
                                'locked' => 'danger',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'active' => 'Hoạt động',
                                'locked' => 'Bị khóa',
                                default => $state,
                            }),

                        TextEntry::make('enrollments_count')
                            ->label('Khóa học đã mua')
                            ->state(fn (User $record): int => $record->enrollments()->count()),
                    ]),

                Section::make('Hồ sơ cá nhân')
                    ->columns(1)
                    ->collapsed()
                    ->schema([
                        TextEntry::make('bio')
                            ->label('Giới thiệu bản thân')
                            ->placeholder('Chưa cập nhật')
                            ->columnSpanFull(),
                    ]),
            ])->columnSpan(1),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Chỉnh sửa'),

            Action::make('lockAccount')
                ->label('Khóa tài khoản')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Khóa tài khoản học viên')
                ->modalDescription('Bạn có chắc muốn khóa tài khoản này? Học viên sẽ không thể đăng nhập cho đến khi được mở khóa.')
                ->modalSubmitActionLabel('Khóa tài khoản')
                ->visible(fn (User $record): bool => $record->status === 'active')
                ->action(function (User $record): void {
                    $record->update(['status' => 'locked']);
                    Notification::make()
                        ->title('Đã khóa tài khoản thành công.')
                        ->success()
                        ->send();
                }),

            Action::make('unlockAccount')
                ->label('Mở khóa tài khoản')
                ->icon('heroicon-o-lock-open')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Mở khóa tài khoản học viên')
                ->modalDescription('Bạn có chắc muốn mở khóa tài khoản này? Học viên sẽ có thể đăng nhập bình thường.')
                ->modalSubmitActionLabel('Mở khóa')
                ->visible(fn (User $record): bool => $record->status === 'locked')
                ->action(function (User $record): void {
                    $record->update(['status' => 'active']);
                    Notification::make()
                        ->title('Mở khóa tài khoản học viên thành công.')
                        ->success()
                        ->send();
                }),

            DeleteAction::make()
                ->label('Xóa học viên')
                ->modalHeading('Xóa học viên')
                ->modalDescription('Hành động này không thể hoàn tác. Học viên có lịch sử đơn hàng sẽ không thể xóa.')
                ->before(function (User $record, DeleteAction $action): void {
                    if ($record->orders()->exists()) {
                        Notification::make()
                            ->title('Không thể xóa do tài khoản có ràng buộc dữ liệu lịch sử.')
                            ->danger()
                            ->send();

                        $action->cancel();
                    }
                }),
        ];
    }
}
