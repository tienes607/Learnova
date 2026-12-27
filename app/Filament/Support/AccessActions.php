<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Services\ManageLearningAccess;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

class AccessActions
{
    public static function enrollment(bool $revoke): Action
    {
        return self::make($revoke ? 'revokeAccess' : 'restoreAccess', $revoke ? 'Thu hồi quyền học' : 'Khôi phục quyền học', $revoke)
            ->authorize('manageAccess')
            ->visible(fn (Enrollment $record): bool => $record->grant && ($record->grant->revoked_at === null) === $revoke)
            ->modalDescription($revoke ? 'Ngừng quyền học của riêng học viên này. Tiến độ và giao dịch được giữ nguyên.'
                : 'Khôi phục quyền đã cấp và giữ tiến độ. Tài khoản và khóa học vẫn phải được phép truy cập.');
    }

    public static function course(bool $block): Action
    {
        return self::make($block ? 'blockCourse' : 'unblockCourse', $block ? 'Chặn truy cập khóa học' : 'Mở lại truy cập', $block)
            ->authorize('update')
            ->visible(fn (Course $record): bool => ($record->blocked_at === null) === $block)
            ->modalDescription(fn (Course $record): string => $block
                ? 'Khóa học sẽ bị ẩn và tạm dừng truy cập của cả học viên cũ. Nếu chỉ muốn dừng bán, hãy gỡ xuất bản.'
                : 'Giữ nguyên trạng thái xuất bản. Lý do chặn trước đây — '.$record->block_reason);
    }

    private static function make(string $name, string $label, bool $restrict): Action
    {
        return Action::make($name)->label($label)->color($restrict ? 'danger' : 'success')
            ->schema([Textarea::make('reason')->label('Lý do')->required()->trim()->maxLength(1000)])
            ->modalSubmitActionLabel($label)
            ->action(function (Enrollment|Course $record, Action $action, array $data, ManageLearningAccess $access) use ($restrict, $label): void {
                try {
                    if ($record instanceof Enrollment) {
                        $access->setRevoked(auth()->user(), $record, $restrict, $data['reason']);
                    } else {
                        $access->setBlocked(auth()->user(), $record, $restrict, $data['reason']);
                    }
                    $record->refresh();
                    Notification::make()->success()->title($label.' thành công.')->send();
                } catch (DomainException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }
            });
    }
}
