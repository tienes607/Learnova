<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Pages\EnrollmentStats;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Collection;

class UserInfolist
{
    /** @return array<Component> */
    public static function profileComponents(): array
    {
        return [
            Group::make([
                self::accountSection(),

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
                            ->label('Khóa học đã ghi danh')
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
        ];
    }

    public static function accountSection(): Section
    {
        return Section::make('Thông tin tài khoản')
            ->columns(2)
            ->schema([
                Flex::make([
                    ImageEntry::make('avatar')
                        ->label('Ảnh đại diện')
                        ->hiddenLabel()
                        ->imageSize(48)
                        ->circular()
                        ->defaultImageUrl(function (User $record): string {
                            $colors = $record->role === 'instructor'
                                ? 'color=F59E0B&background=FEF3C7'
                                : 'color=7F9CF5&background=EBF4FF';

                            return 'https://ui-avatars.com/api/?name='.urlencode($record->name).'&'.$colors;
                        })
                        ->grow(false),
                    TextEntry::make('name')->label('Họ và tên'),
                ])->dense()->verticallyAlignCenter()->columnSpanFull(),

                TextEntry::make('email')
                    ->label('Email')
                    ->copyable()
                    ->columnSpanFull(),

                TextEntry::make('phone')
                    ->label('Số điện thoại')
                    ->placeholder('Chưa cập nhật'),

                TextEntry::make('email_verified_at')
                    ->label('Xác thực email')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Chưa xác thực'),
            ]);
    }

    public static function enrollmentHistory(): Section
    {
        return Section::make('Lịch sử ghi danh khóa học')
            ->columnSpanFull()
            ->headerActions([
                Action::make('viewProgress')
                    ->label('Xem tiến độ học tập')
                    ->visible(EnrollmentStats::canAccess())
                    ->url(fn (User $record): string => EnrollmentStats::getUrl([
                        'filters' => ['learner' => ['value' => $record->id]],
                    ])),
            ])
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
                            ->color('primary')
                            ->url(fn (Enrollment $record): ?string => $record->course
                                ? CourseResource::getUrl('view', ['record' => $record->course])
                                : null)
                            ->placeholder('Khóa học không còn tồn tại'),

                        TextEntry::make('grant.source')
                            ->badge()
                            ->placeholder('Chưa cấp quyền')
                            ->formatStateUsing(fn (string $state): string => EnrollmentGrant::SOURCE_LABELS[$state]),

                        TextEntry::make('enrolled_at')
                            ->dateTime('d/m/Y H:i'),

                        TextEntry::make('started_at')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('Chưa bắt đầu'),
                    ])
                    ->placeholder('Học viên chưa ghi danh khóa học nào.'),
            ]);
    }
}
