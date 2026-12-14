<?php

namespace App\Filament\Support;

use App\Models\Review;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use PDOException;

class ReviewActions
{
    public static function deleteAction(): Action
    {
        return Action::make('delete_review')
            ->label('Xóa vi phạm')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Xóa Review vi phạm')
            ->modalDescription('Review sẽ bị ẩn khỏi hiển thị công khai. Hành động này không thể hoàn tác.')
            ->modalSubmitActionLabel('Xóa')
            ->visible(fn (Review $record): bool => ! $record->trashed())
            ->action(function (Review $record, Action $action): void {
                try {
                    $record->removeForViolation(auth()->user());
                } catch (PDOException $exception) {
                    DatabaseFailure::notify($exception, 'Không thể gỡ đánh giá.');
                    $action->cancel();
                }

                Notification::make()->title('Đã xóa review vi phạm thành công.')->success()->send();
            });
    }
}
