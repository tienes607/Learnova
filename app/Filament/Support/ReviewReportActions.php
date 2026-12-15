<?php

namespace App\Filament\Support;

use App\Models\ReviewReport;
use App\Services\ResolveReviewReport;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use PDOException;

class ReviewReportActions
{
    /** @return array<Action> */
    public static function make(): array
    {
        return [
            Action::make('resolve_remove')
                ->label('Gỡ đánh giá')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->modalHeading('Gỡ đánh giá vi phạm')
                ->modalDescription('Đánh giá sẽ được gỡ khỏi khóa học. Kết luận của bạn sẽ được lưu trong báo cáo.')
                ->modalSubmitActionLabel('Gỡ đánh giá')
                ->schema([Textarea::make('resolution')->label('Kết quả xử lý')->required()->rows(3)])
                ->visible(fn (ReviewReport $record): bool => $record->status === 'pending')
                ->action(fn (ReviewReport $record, array $data) => self::resolve($record, $data['resolution'], removeReview: true)),

            Action::make('dismiss')
                ->label('Bỏ qua báo cáo')
                ->icon('heroicon-o-x-circle')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Bỏ qua báo cáo')
                ->modalDescription('Báo cáo sẽ được đóng và đánh giá được giữ nguyên.')
                ->modalSubmitActionLabel('Bỏ qua báo cáo')
                ->visible(fn (ReviewReport $record): bool => $record->status === 'pending')
                ->action(fn (ReviewReport $record) => self::resolve($record, 'Bỏ qua báo cáo.', removeReview: false)),
        ];
    }

    private static function resolve(ReviewReport $record, string $resolution, bool $removeReview): void
    {
        try {
            $updated = app(ResolveReviewReport::class)->handle($record, auth()->user(), $resolution, $removeReview);
        } catch (PDOException $exception) {
            DatabaseFailure::notify($exception, 'Không thể xử lý báo cáo.');

            return;
        }

        $record->refresh();

        if ($updated) {
            Notification::make()->title('Xử lý báo cáo thành công.')->success()->send();
        } else {
            Notification::make()->title('Báo cáo đã được xử lý trước đó.')->warning()->send();
        }
    }
}
