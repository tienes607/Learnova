<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Models\Enrollment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ViewInstructor extends ViewRecord
{
    protected static string $resource = InstructorResource::class;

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
                            ->defaultImageUrl(fn (User $record): string => 'https://ui-avatars.com/api/?name='.urlencode($record->name).'&color=F59E0B&background=FEF3C7')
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

                Section::make('Thống kê giảng dạy')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('courses_count')
                            ->label('Số khóa học')
                            ->state(fn (User $record): int => $record->taughtCourses()->count()),

                        TextEntry::make('students_count')
                            ->label('Số học viên')
                            ->state(fn (User $record): int => Enrollment::query()
                                ->whereHas('course', fn (Builder $query): Builder => $query->where('instructor_id', $record->id))
                                ->count()),

                        TextEntry::make('total_revenue')
                            ->label('Doanh thu giảng viên')
                            ->state(fn (User $record): string => number_format(
                                (float) $record->revenueAllocations()->sum('instructor_amount'),
                                0,
                                ',',
                                '.'
                            ).' VND'),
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

                        IconEntry::make('payouts_blocked')
                            ->label('Khóa thanh toán')
                            ->boolean(),
                    ]),

                Section::make('Hồ sơ giảng viên')
                    ->columns(1)
                    ->collapsed()
                    ->schema([
                        TextEntry::make('experience')
                            ->label('Kinh nghiệm giảng dạy / Chuyên môn')
                            ->placeholder('Chưa cập nhật')
                            ->columnSpanFull(),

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
}
