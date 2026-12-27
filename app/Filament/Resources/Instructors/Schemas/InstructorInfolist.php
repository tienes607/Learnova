<?php

namespace App\Filament\Resources\Instructors\Schemas;

use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Models\User;
use App\Services\InstructorRevenueSummary;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;

class InstructorInfolist
{
    /** @return array<Component> */
    public static function components(): array
    {
        return [
            Group::make([
                UserInfolist::accountSection(),

                Section::make('Thống kê giảng dạy')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('courses_count')
                            ->label('Số khóa học')
                            ->state(fn (User $record): int => $record->taughtCourses()->count()),

                        TextEntry::make('students_count')
                            ->label('Số học viên')
                            ->state(fn (User $record): int => $record->teachingEnrollments()
                                ->distinct()->count('user_id')),

                        TextEntry::make('total_revenue')
                            ->label('Doanh thu giảng viên')
                            ->state(function (User $record, InstructorRevenueSummary $summary): string {
                                $instructor = $summary->withBalances(User::query())->find($record->getKey());

                                return $summary->formatAmount($instructor ? $summary->fromBalances($instructor)['earned'] : null);
                            }),

                        TextEntry::make('published_courses_count')
                            ->label('Khóa đã xuất bản')
                            ->state(fn (User $record): int => $record->taughtCourses()->where('status', 'published')->count()),

                        TextEntry::make('enrollments_count')
                            ->label('Lượt ghi danh')
                            ->state(fn (User $record): int => $record->teachingEnrollments()->count()),

                        TextEntry::make('last_enrolled_at')
                            ->label('Ghi danh gần nhất')
                            ->state(fn (User $record): ?string => $record->teachingEnrollments()->max('enrolled_at'))
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('Chưa có ghi danh'),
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
                    ->collapsible()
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
        ];
    }
}
