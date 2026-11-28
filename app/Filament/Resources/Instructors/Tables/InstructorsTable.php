<?php

namespace App\Filament\Resources\Instructors\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class InstructorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ImageColumn::make('avatar')
                    ->label('Ảnh đại diện')
                    ->circular()
                    ->defaultImageUrl(fn (User $record): string => 'https://ui-avatars.com/api/?name='.urlencode($record->name).'&color=F59E0B&background=FEF3C7')
                    ->toggleable(),

                TextColumn::make('name')
                    ->label('Họ và tên')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->toggleable(),

                TextColumn::make('phone')
                    ->label('Điện thoại')
                    ->searchable()
                    ->placeholder('Chưa cập nhật')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('experience')
                    ->label('Kinh nghiệm')
                    ->limit(50)
                    ->placeholder('Chưa cập nhật')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('taught_courses_count')
                    ->label('Số khóa học')
                    ->counts('taughtCourses')
                    ->sortable()
                    ->toggleable(),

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
                    })
                    ->toggleable(),

                IconColumn::make('payouts_blocked')
                    ->label('Khóa thanh toán')
                    ->boolean()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),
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
                EditAction::make()->label('Sửa'),

                Action::make('lock')
                    ->label('Khóa')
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
                    }),

                Action::make('unlock')
                    ->label('Mở khóa')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Mở khóa tài khoản giảng viên')
                    ->modalDescription('Các quyền thao tác trên khóa học sẽ được khôi phục ngay.')
                    ->modalSubmitActionLabel('Mở khóa')
                    ->visible(fn (User $record): bool => $record->status === 'locked')
                    ->action(function (User $record): void {
                        $record->update(['status' => 'active']);
                        Notification::make()
                            ->title('Mở khóa tài khoản giảng viên thành công.')
                            ->success()
                            ->send();
                    }),

                DeleteAction::make()
                    ->label('Xóa')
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
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->modalHeading('Xóa các giảng viên đã chọn')
                        ->modalDescription('Giảng viên đang có khóa học hoạt động sẽ không thể xóa.')
                        ->before(function (Collection $records, DeleteBulkAction $action): void {
                            $hasActiveCourses = $records->contains(
                                fn (User $record): bool => $record->taughtCourses()
                                    ->whereNull('deleted_at')
                                    ->where('status', 'published')
                                    ->exists()
                            );

                            if ($hasActiveCourses) {
                                Notification::make()
                                    ->title('Không thể xóa giảng viên đang có khóa học hoạt động.')
                                    ->danger()
                                    ->send();

                                $action->cancel();
                            }
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Chưa có dữ liệu giảng viên trong hệ thống.');
    }
}
