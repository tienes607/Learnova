<?php

namespace App\Filament\Resources\ReviewReports\Pages;

use App\Filament\Resources\ReviewReports\ReviewReportResource;
use App\Filament\Support\ReviewReportActions;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewReviewReport extends ViewRecord
{
    protected static string $resource = ReviewReportResource::class;

    protected function getHeaderActions(): array
    {
        return ReviewReportActions::make();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin báo cáo')
                ->columns(2)
                ->schema([
                    TextEntry::make('review_id')
                        ->label('Mã đánh giá')
                        ->copyable(),

                    TextEntry::make('status')
                        ->label('Trạng thái')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'pending' => 'Chờ xử lý',
                            'resolved' => 'Đã xử lý',
                            'dismissed' => 'Bỏ qua',
                            default => $state,
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'pending' => 'warning',
                            'resolved' => 'success',
                            'dismissed' => 'secondary',
                            default => 'secondary',
                        }),

                    TextEntry::make('reason')
                        ->label('Lý do báo cáo')
                        ->columnSpanFull(),

                    TextEntry::make('resolution')
                        ->label('Kết quả xử lý')
                        ->columnSpanFull()
                        ->placeholder('Chưa xử lý'),

                    TextEntry::make('created_at')
                        ->label('Ngày báo cáo')
                        ->dateTime('d/m/Y H:i:s'),

                    TextEntry::make('resolved_at')
                        ->label('Ngày xử lý')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa xử lý'),
                ]),

            Section::make('Đánh giá bị báo cáo')
                ->columns(2)
                ->schema([
                    TextEntry::make('review.enrollment.course.title')
                        ->label('Khóa học')
                        ->columnSpanFull(),

                    TextEntry::make('review.enrollment.learner.name')
                        ->label('Học viên đánh giá')
                        ->placeholder('Học viên đã xóa tài khoản'),

                    TextEntry::make('review.rating')
                        ->label('Số sao')
                        ->formatStateUsing(fn (?int $state): string => $state ? str_repeat('⭐', $state)." ({$state}/5)" : 'N/A')
                        ->placeholder('N/A'),

                    TextEntry::make('review.comment')
                        ->label('Nội dung')
                        ->columnSpanFull()
                        ->placeholder('(Không có nhận xét)'),

                    TextEntry::make('review.deleted_at')
                        ->label('Thời điểm gỡ đánh giá')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa xóa'),
                ]),

            Section::make('Người báo cáo')
                ->columns(2)
                ->schema([
                    TextEntry::make('reporter.name')
                        ->label('Họ và tên'),

                    TextEntry::make('reporter.email')
                        ->label('Email'),
                ]),

            Section::make('Người xử lý')
                ->columns(2)
                ->schema([
                    TextEntry::make('resolver.name')
                        ->label('Họ và tên')
                        ->placeholder('Chưa xử lý'),

                    TextEntry::make('resolver.email')
                        ->label('Email')
                        ->placeholder('Chưa xử lý'),
                ]),
        ]);
    }
}
