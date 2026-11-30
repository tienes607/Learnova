<?php

namespace App\Filament\Resources\ReviewReports\Pages;

use App\Filament\Resources\ReviewReports\ReviewReportResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewReviewReport extends ViewRecord
{
    protected static string $resource = ReviewReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resolve_remove')
                ->label('Gỡ Review')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->modalHeading('Gỡ Review vi phạm')
                ->form([
                    Textarea::make('resolution')
                        ->label('Kết quả xử lý')
                        ->required()
                        ->rows(3),
                ])
                ->visible(fn (): bool => $this->record->status === 'pending')
                ->action(function (array $data): void {
                    $this->record->update([
                        'status' => 'resolved',
                        'resolved_by' => auth()->id(),
                        'resolved_at' => now(),
                        'resolution' => $data['resolution'],
                    ]);

                    if ($this->record->review && $this->record->review->deleted_at === null) {
                        $this->record->review->update([
                            'status' => 'deleted',
                            'deleted_at' => now(),
                        ]);
                    }

                    Notification::make()
                        ->title('Xử lý báo cáo thành công.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['status', 'resolved_at', 'resolved_by']);
                }),

            Action::make('dismiss')
                ->label('Bỏ qua')
                ->icon('heroicon-o-x-circle')
                ->color('secondary')
                ->requiresConfirmation()
                ->modalSubmitActionLabel('Bỏ qua')
                ->visible(fn (): bool => $this->record->status === 'pending')
                ->action(function (): void {
                    $this->record->update([
                        'status' => 'dismissed',
                        'resolved_by' => auth()->id(),
                        'resolved_at' => now(),
                    ]);

                    Notification::make()
                        ->title('Đã bỏ qua báo cáo.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['status', 'resolved_at', 'resolved_by']);
                }),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin Báo cáo')
                ->columns(2)
                ->schema([
                    TextEntry::make('review_id')
                        ->label('Mã Review')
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

            Section::make('Review bị báo cáo')
                ->columns(2)
                ->schema([
                    TextEntry::make('review.enrollment.learner.name')
                        ->label('Học viên đánh giá')
                        ->placeholder('Review đã bị xóa'),

                    TextEntry::make('review.rating')
                        ->label('Số sao')
                        ->formatStateUsing(fn (?int $state): string => $state ? str_repeat('⭐', $state)." ({$state}/5)" : 'N/A')
                        ->placeholder('N/A'),

                    TextEntry::make('review.comment')
                        ->label('Nội dung')
                        ->columnSpanFull()
                        ->placeholder('(Không có nhận xét)'),

                    TextEntry::make('review.deleted_at')
                        ->label('Thời điểm xóa review')
                        ->dateTime('d/m/Y H:i:s')
                        ->placeholder('Chưa xóa'),
                ]),
        ]);
    }
}
