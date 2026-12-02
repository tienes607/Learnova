<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\User;
use App\Services\CourseGovernance;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use InvalidArgumentException;

class CourseManagementActions
{
    public static function approveAction(
        string $name = 'approve',
        ?Closure $afterAction = null,
        ?Closure $previewSubmission = null,
    ): Action {
        return Action::make($name)
            ->label($name === 'approve' ? 'Duyệt' : 'Duyệt khóa học')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Duyệt khóa học')
            ->modalDescription('Khóa học sẽ được duyệt và tự động xuất bản công khai cho học viên.')
            ->modalSubmitActionLabel('Xác nhận duyệt')
            ->authorize('approve')
            ->visible(fn (Course $record): bool => $previewSubmission ? $previewSubmission()?->status === 'pending' : $record->hasPendingSubmission())
            ->action(function (Course $record) use ($afterAction, $previewSubmission): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->approve($actor, $record, $previewSubmission ? $previewSubmission() : $record->pendingSubmission);
                } catch (InvalidArgumentException $exception) {
                    Notification::make()
                        ->title($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Đã duyệt khóa học.')
                    ->body('Khóa học đã được xuất bản công khai.')
                    ->success()
                    ->send();

                if ($afterAction !== null) {
                    $afterAction($record);
                }
            });
    }

    public static function rejectAction(
        string $name = 'reject',
        ?Closure $afterAction = null,
        ?Closure $previewSubmission = null,
    ): Action {
        return Action::make($name)
            ->label('Từ chối')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Từ chối khóa học')
            ->modalDescription('Nhập lý do từ chối để giảng viên chỉnh sửa và gửi duyệt lại.')
            ->modalSubmitActionLabel('Xác nhận từ chối')
            ->form([
                Textarea::make('reason')
                    ->label('Lý do từ chối')
                    ->required()
                    ->rows(4)
                    ->maxLength(1000)
                    ->placeholder('Nhập lý do từ chối để giảng viên chỉnh sửa...')
                    ->validationMessages([
                        'required' => 'Vui lòng nhập lý do từ chối khóa học.',
                    ]),
            ])
            ->authorize('reject')
            ->visible(fn (Course $record): bool => $previewSubmission ? $previewSubmission()?->status === 'pending' : $record->hasPendingSubmission())
            ->action(function (Course $record, array $data) use ($afterAction, $previewSubmission): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->reject($actor, $record, (string) ($data['reason'] ?? ''), $previewSubmission ? $previewSubmission() : $record->pendingSubmission);
                } catch (InvalidArgumentException $exception) {
                    Notification::make()
                        ->title($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Từ chối khóa học thành công.')
                    ->success()
                    ->send();

                if ($afterAction !== null) {
                    $afterAction($record);
                }
            });
    }

    public static function publishAction(
        string $name = 'publish',
        ?Closure $afterAction = null,
    ): Action {
        return Action::make($name)
            ->label('Xuất bản')
            ->icon('heroicon-o-globe-alt')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Xuất bản khóa học')
            ->modalDescription('Khóa học sẽ hiển thị công khai và học viên có thể tìm kiếm và mua.')
            ->modalSubmitActionLabel('Xuất bản')
            ->visible(fn (Course $record): bool => in_array($record->status, ['draft', 'unpublished'], true) && ! $record->hasPendingSubmission())
            ->action(function (Course $record) use ($afterAction): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->publish($actor, $record);
                } catch (InvalidArgumentException $exception) {
                    Notification::make()
                        ->title($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Xuất bản khóa học thành công.')
                    ->success()
                    ->send();

                if ($afterAction !== null) {
                    $afterAction($record);
                }
            });
    }

    public static function unpublishAction(
        string $name = 'unpublish',
        ?Closure $afterAction = null,
    ): Action {
        return Action::make($name)
            ->label('Gỡ xuất bản')
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Gỡ xuất bản khóa học')
            ->modalDescription('Khóa học sẽ bị ẩn khỏi cửa hàng. Học viên đã mua trước đó vẫn có thể truy cập bình thường.')
            ->modalSubmitActionLabel('Gỡ xuất bản')
            ->form([
                Textarea::make('reason')
                    ->label('Lý do gỡ xuất bản (tùy chọn)')
                    ->rows(3)
                    ->maxLength(500)
                    ->placeholder('Nhập lý do gỡ xuất bản...'),
            ])
            ->visible(fn (Course $record): bool => $record->status === 'published')
            ->action(function (Course $record, array $data) use ($afterAction): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->unpublish($actor, $record, $data['reason'] ?? null);
                } catch (InvalidArgumentException $exception) {
                    Notification::make()
                        ->title($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Gỡ xuất bản khóa học thành công.')
                    ->success()
                    ->send();

                if ($afterAction !== null) {
                    $afterAction($record);
                }
            });
    }

    public static function deleteAction(string $label = 'Xóa'): DeleteAction
    {
        return DeleteAction::make()
            ->label($label)
            ->modalHeading('Xóa khóa học')
            ->modalDescription('Khóa học sẽ bị xóa mềm khỏi hệ thống. Khóa học đã có học viên ghi danh hoặc có đơn hàng sẽ không thể xóa.')
            ->modalSubmitActionLabel('Xác nhận xóa')
            ->before(function (Course $record, DeleteAction $action): void {
                if (app(CourseGovernance::class)->hasDeletionConstraints($record)) {
                    Notification::make()
                        ->title('Không thể xóa khóa học đã có học viên. Vui lòng Unpublish.')
                        ->danger()
                        ->send();

                    $action->cancel();
                }
            })
            ->using(function (Course $record): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                app(CourseGovernance::class)->softDelete($actor, $record);
            })
            ->successNotificationTitle('Xóa khóa học thành công.');
    }
}
