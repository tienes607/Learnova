<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\ReviewActions;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewReview extends ViewRecord
{
    protected static string $resource = ReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ReviewActions::deleteAction()->after(fn () => $this->refreshFormData(['deleted_at'])),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin Đánh giá')
                ->columns(2)
                ->schema([
                    TextEntry::make('rating')
                        ->label('Số sao')
                        ->formatStateUsing(fn (int $state): string => str_repeat('⭐', $state)." ({$state}/5)"),

                    TextEntry::make('status')
                        ->label('Trạng thái')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'published' => 'Hiển thị',
                            'hidden' => 'Đã ẩn',
                            'deleted' => 'Đã gỡ',
                            default => $state,
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'published' => 'success',
                            'hidden' => 'danger',
                            'deleted' => 'gray',
                            default => 'secondary',
                        }),

                    TextEntry::make('comment')
                        ->label('Nội dung nhận xét')
                        ->columnSpanFull()
                        ->placeholder('(Không có nhận xét)'),

                    TextEntry::make('deleted_at')
                        ->label('Thời điểm xóa')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa xóa'),

                    TextEntry::make('created_at')
                        ->label('Ngày tạo')
                        ->dateTime('d/m/Y H:i:s'),
                ]),

            Section::make('Thông tin Học viên')
                ->columns(2)
                ->schema([
                    TextEntry::make('enrollment.learner.name')
                        ->label('Họ và tên'),

                    TextEntry::make('enrollment.learner.email')
                        ->label('Email'),
                ]),

            Section::make('Thông tin Khóa học')
                ->columns(2)
                ->schema([
                    TextEntry::make('enrollment.course.title')
                        ->label('Tên khóa học'),

                    TextEntry::make('enrollment.course.instructor.name')
                        ->label('Giảng viên'),
                ]),
        ]);
    }
}
