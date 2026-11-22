<?php

namespace App\Filament\Resources\Instructors\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InstructorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Họ và tên')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('courses_count')
                    ->label('Số khóa học')
                    ->counts('courses')
                    ->sortable(),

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
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'active' => 'Hoạt động',
                        'locked' => 'Bị khóa',
                    ]),
            ])
            ->actions([
                ViewAction::make()->label('Xem'),

                Action::make('lock')
                    ->label('Khóa')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Khóa tài khoản giảng viên')
                    ->modalDescription('Giảng viên sẽ không thể đăng nhập hoặc chỉnh sửa khóa học.')
                    ->visible(fn (User $record): bool => $record->status === 'active')
                    ->action(function (User $record): void {
                        $record->update(['status' => 'locked']);
                        Notification::make()
                            ->title('Đã khóa tài khoản giảng viên thành công.')
                            ->success()
                            ->send();
                    }),

                Action::make('unlock')
                    ->label('Mở khóa')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Mở khóa tài khoản giảng viên')
                    ->modalDescription('Các quyền thao tác trên khóa học sẽ được khôi phục ngay.')
                    ->visible(fn (User $record): bool => $record->status === 'locked')
                    ->action(function (User $record): void {
                        $record->update(['status' => 'active']);
                        Notification::make()
                            ->title('Mở khóa tài khoản giảng viên thành công.')
                            ->success()
                            ->send();
                    }),

                Action::make('delete')
                    ->label('Xóa')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Xóa giảng viên')
                    ->modalDescription('Hành động này không thể hoàn tác. Giảng viên có khóa học đang hoạt động sẽ không thể xóa.')
                    ->action(function (User $record): void {
                        $activeCourses = $record->courses()->whereNull('deleted_at')
                            ->where('status', 'published')
                            ->count();

                        if ($activeCourses > 0) {
                            Notification::make()
                                ->title('Không thể xóa giảng viên đang có khóa học hoạt động.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $record->delete();
                        Notification::make()
                            ->title('Xóa giảng viên thành công.')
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
