<?php

namespace App\Filament\Resources\Instructors\Pages;

use App\Filament\Resources\Instructors\InstructorResource;
use App\Filament\Support\UserAccountActions;
use App\Models\Enrollment;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;

class ViewInstructor extends ViewRecord
{
    protected static string $resource = InstructorResource::class;

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Không tìm thấy thông tin giảng viên.')
                ->danger()
                ->send();

            throw new HttpResponseException(redirect(static::getResource()::getUrl('index')));
        }
    }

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
                            ->state(fn (User $record): int => $record->taughtCourses()->whereNull('deleted_at')->count()),

                        TextEntry::make('students_count')
                            ->label('Số học viên')
                            ->state(fn (User $record): int => Enrollment::query()
                                ->whereHas('course', fn (Builder $query): Builder => $query->where('instructor_id', $record->id))
                                ->distinct()->count('user_id')),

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

            Section::make('Danh sách khóa học của giảng viên')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('taughtCourses')
                        ->hiddenLabel()
                        ->state(fn (User $record): Collection => $record->taughtCourses()
                            ->whereNull('deleted_at')
                            ->with('category')
                            ->withCount('enrollments')
                            ->latest('created_at')
                            ->get())
                        ->table([
                            TableColumn::make('Tên khóa học'),
                            TableColumn::make('Danh mục'),
                            TableColumn::make('Trạng thái'),
                            TableColumn::make('Giá'),
                            TableColumn::make('Học viên'),
                            TableColumn::make('Ngày tạo'),
                        ])
                        ->schema([
                            TextEntry::make('title'),

                            TextEntry::make('category.name')
                                ->placeholder('Chưa phân loại'),

                            TextEntry::make('status')
                                ->badge()
                                ->color(fn (string $state): string => match ($state) {
                                    'published' => 'success',
                                    'pending' => 'warning',
                                    'approved' => 'info',
                                    'unpublished', 'rejected' => 'danger',
                                    default => 'gray',
                                })
                                ->formatStateUsing(fn (string $state): string => match ($state) {
                                    'draft' => 'Nháp',
                                    'pending' => 'Chờ duyệt',
                                    'approved' => 'Đã duyệt',
                                    'published' => 'Đã xuất bản',
                                    'unpublished' => 'Đã gỡ',
                                    'rejected' => 'Từ chối',
                                    default => $state,
                                }),

                            TextEntry::make('price')
                                ->money('VND'),

                            TextEntry::make('enrollments_count'),

                            TextEntry::make('created_at')
                                ->dateTime('d/m/Y H:i'),
                        ])
                        ->placeholder('Giảng viên chưa có khóa học nào.'),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Chỉnh sửa'),
            UserAccountActions::changeRoleAction(),
            UserAccountActions::lockAction(name: 'lockAccount', isInstructor: true),
            UserAccountActions::unlockAction(name: 'unlockAccount', isInstructor: true),
            UserAccountActions::deleteInstructorAction(label: 'Xóa giảng viên'),
        ];
    }
}
