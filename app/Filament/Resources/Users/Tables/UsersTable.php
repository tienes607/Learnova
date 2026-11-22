<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('name')
                    ->label('Họ và tên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),

                BadgeColumn::make('role')
                    ->label('Vai trò')
                    ->colors([
                        'warning' => 'instructor',
                        'success' => 'student',
                        'danger' => 'admin',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'admin' => 'Quản trị viên',
                        'instructor' => 'Giảng viên',
                        'student' => 'Học viên',
                        default => $state,
                    }),

                BadgeColumn::make('status')
                    ->label('Trạng thái')
                    ->colors([
                        'success' => 'active',
                        'danger' => 'locked',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Hoạt động',
                        'locked' => 'Bị khóa',
                        default => $state,
                    }),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Vai trò')
                    ->options([
                        'student' => 'Học viên',
                        'instructor' => 'Giảng viên',
                        'admin' => 'Quản trị viên',
                    ]),

                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'active' => 'Hoạt động',
                        'locked' => 'Bị khóa',
                    ]),
            ])
            ->actions([
                ViewAction::make()->label('Xem'),
                EditAction::make()->label('Sửa'),

                Action::make('lock')
                    ->label('Khóa')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Người dùng sẽ không thể đăng nhập sau khi bị khóa.')
                    ->visible(fn (User $record): bool => $record->status === 'active')
                    ->action(function (User $record): void {
                        $record->update(['status' => 'locked']);
                        Notification::make()
                            ->title('Đã khóa tài khoản thành công.')
                            ->success()
                            ->send();
                    }),

                Action::make('unlock')
                    ->label('Mở khóa')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Tài khoản sẽ được khôi phục trạng thái hoạt động.')
                    ->visible(fn (User $record): bool => $record->status === 'locked')
                    ->action(function (User $record): void {
                        $record->update(['status' => 'active']);
                        Notification::make()
                            ->title('Mở khóa tài khoản học viên thành công.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Xóa đã chọn'),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
