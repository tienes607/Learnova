<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Filament\Support\UserAccountActions;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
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

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->recordAction('quickView')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ImageColumn::make('avatar')
                    ->label('Ảnh đại diện')
                    ->circular()
                    ->defaultImageUrl(fn (User $record): string => 'https://ui-avatars.com/api/?name='.urlencode($record->name).'&color=7F9CF5&background=EBF4FF')
                    ->toggleable(),

                TextColumn::make('name')
                    ->label('Họ và tên')
                    ->action(UserAccountActions::quickViewAction(
                        UserInfolist::profileComponents(...),
                        fn (): array => [UserInfolist::enrollmentHistory()],
                    ))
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

                TextColumn::make('bio')
                    ->label('Tiểu sử')
                    ->limit(50)
                    ->placeholder('Chưa cập nhật')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('experience')
                    ->label('Kinh nghiệm')
                    ->limit(50)
                    ->placeholder('Chưa cập nhật')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                BadgeColumn::make('role')
                    ->label('Vai trò')
                    ->colors([
                        'primary' => 'student',
                        'warning' => 'instructor',
                        'danger' => 'admin',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'student' => 'Học viên',
                        'instructor' => 'Giảng viên',
                        'admin' => 'Quản trị viên',
                        default => $state,
                    })
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('enrollments_count')
                    ->label('Khóa học')
                    ->counts('enrollments')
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

                TextColumn::make('email_verified_at')
                    ->label('Xác thực email')
                    ->dateTime('d/m/Y')
                    ->placeholder('Chưa xác thực')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('updated_at')
                    ->label('Cập nhật lần cuối')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('deleted_at')
                    ->label('Ngày xóa')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Chưa xóa')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
                ActionGroup::make([
                    ViewAction::make()->label('Xem'),
                    EditAction::make()->label('Sửa'),
                    UserAccountActions::changeRoleAction(),
                    UserAccountActions::lockAction(),
                    UserAccountActions::unlockAction(),
                    UserAccountActions::deleteStudentAction(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->modalHeading('Xóa các học viên đã chọn')
                        ->modalDescription('Chỉ những học viên không có ràng buộc dữ liệu mới có thể xóa.')
                        ->modalSubmitActionLabel('Xác nhận xóa')
                        ->schema([UserAccountActions::studentDeletionConfirmation()])
                        ->before(function (Collection $records, DeleteBulkAction $action): void {
                            $governance = app(UserAccountGovernance::class);
                            $hasConstraints = $records->contains(
                                fn (User $record): bool => $governance->hasStudentDeletionConstraints($record)
                            );

                            if ($hasConstraints) {
                                Notification::make()
                                    ->title('Không thể xóa do tài khoản có ràng buộc dữ liệu lịch sử.')
                                    ->danger()
                                    ->send();

                                $action->cancel();
                            }
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Không có kết quả phù hợp.');
    }
}
