<?php

namespace App\Filament\Support;

use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\User;
use App\Services\CourseGovernance;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use PDOException;

class CourseManagementActions
{
    private static function mountReview(Course $record, ListCourses|ViewCourse $livewire, ?Schema $schema): void
    {
        if ($livewire instanceof ListCourses) {
            $livewire->previewSubmission = $record->pendingSubmission ?? $record->publishedRevision?->submission;
        }

        $schema?->fill();
    }

    private static function reviewSubmission(ListCourses|ViewCourse $livewire): CourseSubmission
    {
        return $livewire->previewSubmission ?? throw new InvalidArgumentException('Khóa học không còn tồn tại hoặc đã thay đổi.');
    }

    private static function reviewPreview(ListCourses|ViewCourse $livewire): ?View
    {
        if ($livewire instanceof ViewCourse || ! $livewire->previewSubmission) {
            return null;
        }

        $revision = $livewire->previewSubmission->revision;

        return view('filament.components.course-submission-preview', [
            'version' => $revision->version_no,
            'revision' => $revision,
            'comparison' => CourseRevisionComparison::forSubmission($livewire->previewSubmission),
            'sections' => CourseCurriculumPreview::sections($revision->content_snapshot),
        ]);
    }

    public static function approveAction(
        string $name = 'approve',
        ?Closure $afterAction = null,
    ): Action {
        return Action::make($name)
            ->label($name === 'approve' ? 'Duyệt' : 'Duyệt khóa học')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->mountUsing(self::mountReview(...))
            ->modalHeading(fn (ListCourses|ViewCourse $livewire): string => 'Duyệt khóa học · '.$livewire->previewSubmission?->revision->title)
            ->modalContent(self::reviewPreview(...))
            ->modalDescription('Khóa học sẽ được duyệt và tự động xuất bản công khai cho học viên.')
            ->modalSubmitActionLabel('Xác nhận duyệt')
            ->authorize('approve')
            ->visible(fn (Course $record, ListCourses|ViewCourse $livewire): bool => $record->blocked_at === null
                && ($livewire instanceof ListCourses ? $record->hasPendingSubmission() : $livewire->previewSubmission?->status === 'pending'))
            ->action(function (Course $record, ListCourses|ViewCourse $livewire) use ($afterAction): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->approve($actor, $record, self::reviewSubmission($livewire));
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
    ): Action {
        return Action::make($name)
            ->label('Từ chối')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->mountUsing(self::mountReview(...))
            ->modalHeading(fn (ListCourses|ViewCourse $livewire): string => 'Từ chối khóa học · '.$livewire->previewSubmission?->revision->title)
            ->modalContent(self::reviewPreview(...))
            ->modalDescription('Nhập lý do từ chối để giảng viên chỉnh sửa và gửi duyệt lại.')
            ->modalSubmitActionLabel('Xác nhận từ chối')
            ->schema([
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
            ->visible(fn (Course $record, ListCourses|ViewCourse $livewire): bool => $livewire instanceof ListCourses
                ? $record->hasPendingSubmission() : $livewire->previewSubmission?->status === 'pending')
            ->action(function (Course $record, array $data, ListCourses|ViewCourse $livewire) use ($afterAction): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->reject($actor, $record, (string) ($data['reason'] ?? ''), self::reviewSubmission($livewire));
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
            ->label('Xuất bản lại')
            ->icon('heroicon-o-globe-alt')
            ->color('success')
            ->requiresConfirmation()
            ->mountUsing(self::mountReview(...))
            ->modalHeading(fn (ListCourses|ViewCourse $livewire): string => 'Xuất bản lại · '.$livewire->previewSubmission?->revision->title)
            ->modalDescription(fn (ListCourses|ViewCourse $livewire): string => 'Khóa học sẽ hiển thị lại phiên bản v'.$livewire->previewSubmission?->revision->version_no.' đã duyệt. Các thay đổi trong bản nháp sẽ không được công khai.')
            ->modalSubmitActionLabel('Xuất bản')
            ->authorize('publish')
            ->visible(fn (Course $record): bool => $record->status === 'unpublished'
                && $record->blocked_at === null
                && ! $record->hasPendingSubmission()
                && $record->publishedRevision?->submission?->status === 'approved')
            ->action(function (Course $record, ListCourses|ViewCourse $livewire) use ($afterAction): void {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return;
                }

                try {
                    app(CourseGovernance::class)->publish($actor, $record, self::reviewSubmission($livewire));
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
                } catch (PDOException $exception) {
                    DatabaseFailure::notify($exception, 'Không thể gỡ xuất bản khóa học.');

                    return;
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
