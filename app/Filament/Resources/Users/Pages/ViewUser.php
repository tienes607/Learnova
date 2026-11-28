<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\UserAccountActions;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    public function mount(int|string $record): void
    {
        try {
            parent::mount($record);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Không tìm thấy thông tin tài khoản.')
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

            Section::make('Lịch sử ghi danh khóa học')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('enrollments')
                        ->hiddenLabel()
                        ->state(fn (User $record): Collection => $record->enrollments()
                            ->with(['course', 'grant'])
                            ->latest('enrolled_at')
                            ->get())
                        ->table([
                            TableColumn::make('Khóa học'),
                            TableColumn::make('Nguồn cấp'),
                            TableColumn::make('Ngày ghi danh'),
                            TableColumn::make('Bắt đầu học'),
                        ])
                        ->schema([
                            TextEntry::make('course.title')
                                ->placeholder('Khóa học không còn tồn tại'),

                            TextEntry::make('grant.source')
                                ->badge()
                                ->formatStateUsing(fn (?string $state): string => match ($state) {
                                    'payment' => 'Thanh toán',
                                    'manual' => 'Cấp thủ công',
                                    'promotion' => 'Khuyến mãi',
                                    default => $state ?? 'Không rõ',
                                }),

                            TextEntry::make('enrolled_at')
                                ->dateTime('d/m/Y H:i'),

                            TextEntry::make('started_at')
                                ->dateTime('d/m/Y H:i')
                                ->placeholder('Chưa bắt đầu'),
                        ])
                        ->placeholder('Học viên chưa ghi danh khóa học nào.'),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Chỉnh sửa'),
            UserAccountActions::changeRoleAction(),
            UserAccountActions::lockAction(name: 'lockAccount'),
            UserAccountActions::unlockAction(name: 'unlockAccount'),
            UserAccountActions::deleteStudentAction(label: 'Xóa học viên'),
        ];
    }
}
