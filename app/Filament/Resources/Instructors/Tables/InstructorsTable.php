<?php

namespace App\Filament\Resources\Instructors\Tables;

use App\Filament\Resources\Instructors\Pages\ViewInstructor;
use App\Filament\Resources\Instructors\RelationManagers\TaughtCoursesRelationManager;
use App\Filament\Resources\Instructors\Schemas\InstructorInfolist;
use App\Filament\Support\UserAccountActions;
use App\Models\User;
use App\Services\UserAccountGovernance;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Livewire;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InstructorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->recordAction('quickView')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withAggregate(
                'teachingEnrollments as students_count',
                DB::raw('distinct enrollments.user_id'),
                'count',
            ))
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
                    ->action(UserAccountActions::quickViewAction(
                        InstructorInfolist::components(...),
                        fn (User $record): array => [
                            Livewire::make(TaughtCoursesRelationManager::class, [
                                'ownerRecord' => $record,
                                'pageClass' => ViewInstructor::class,
                            ])->key('taught-courses-'.$record->getKey()),
                        ],
                        isInstructor: true,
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

                TextColumn::make('published_courses_count')
                    ->label('Đã xuất bản')
                    ->counts(['taughtCourses as published_courses_count' => fn (Builder $query): Builder => $query->where('status', 'published')])
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('students_count')
                    ->label('Số học viên')
                    ->tooltip('Mỗi học viên được tính một lần cho mỗi giảng viên.')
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
                ActionGroup::make([
                    ViewAction::make()->label('Xem'),
                    EditAction::make()->label('Sửa'),
                    UserAccountActions::changeRoleAction(),
                    UserAccountActions::lockAction(isInstructor: true),
                    UserAccountActions::unlockAction(isInstructor: true),
                    UserAccountActions::deleteInstructorAction(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->modalHeading('Xóa các giảng viên đã chọn')
                        ->modalDescription('Giảng viên đang có khóa học hoạt động hoặc có học viên theo học sẽ không thể xóa.')
                        ->before(function (Collection $records, DeleteBulkAction $action): void {
                            $governance = app(UserAccountGovernance::class);
                            $hasActiveCourses = $records->contains(
                                fn (User $record): bool => $governance->hasInstructorDeletionConstraints($record)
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
