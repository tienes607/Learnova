<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use Filament\Actions\Action;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewReview extends ViewRecord
{
    protected static string $resource = ReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete_review')
                ->label('Xóa vi phạm')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Xóa Review vi phạm')
                ->modalDescription('Review sẽ bị ẩn khỏi hiển thị công khai. Hành động này không thể hoàn tác.')
                ->modalSubmitActionLabel('Xóa')
                ->visible(fn (): bool => $this->record->deleted_at === null)
                ->action(function (): void {
                    $this->record->update([
                        'status' => 'deleted',
                        'deleted_at' => now(),
                    ]);
                    Notification::make()
                        ->title('Đã xóa review vi phạm thành công.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['deleted_at']);
                }),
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
