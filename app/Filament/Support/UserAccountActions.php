<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Services\UserAccountGovernance;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use PDOException;

class UserAccountActions
{
    public const ACCOUNT_NOT_FOUND = 'Lỗi: Tài khoản không tồn tại.';

    public static function quickViewAction(Closure $profile, Closure $courses, bool $isInstructor = false): ViewAction
    {
        return ViewAction::make('quickView')
            ->label('Xem nhanh')
            ->modal()
            ->modalHeading(fn (User $record): string => $record->name)
            ->modalWidth('4xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->extraModalFooterActions([
                EditAction::make()->label('Chỉnh sửa'),
                self::changeRoleAction()->label('Đổi vai trò')->cancelParentActions(),
                self::lockAction(isInstructor: $isInstructor)->label('Khóa tài khoản'),
                self::unlockAction(isInstructor: $isInstructor)->label('Mở khóa tài khoản'),
                ($isInstructor ? self::deleteInstructorAction() : self::deleteStudentAction())
                    ->label('Xóa tài khoản')
                    ->cancelParentActions(),
            ])
            ->modalCancelActionLabel('Đóng')
            ->schema([
                Tabs::make('Chi tiết')
                    ->extraAlpineAttributes([
                        'x-on:livewire:navigating.document' => '$el.dataset.historyTab = tab',
                        'x-init' => 'if (getTabs().includes($el.dataset.historyTab)) tab = $el.dataset.historyTab',
                    ])
                    ->contained(false)
                    ->dense()
                    ->tabs([
                        Tab::make('Hồ sơ')->columns(2)->schema($profile),
                        Tab::make('Khóa học')->schema($courses),
                    ]),
            ]);
    }

    public static function lockAction(
        string $name = 'lock',
        bool $isInstructor = false,
        ?Closure $afterAction = null,
    ): Action {
        $entityLabel = $isInstructor ? 'giảng viên' : 'học viên';

        return Action::make($name)
            ->label($name === 'lock' ? 'Khóa' : 'Khóa tài khoản')
            ->icon('heroicon-o-lock-closed')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading("Khóa tài khoản {$entityLabel}")
            ->modalDescription(
                $isInstructor
                    ? 'Giảng viên sẽ bị buộc đăng xuất và không thể đăng nhập hoặc chỉnh sửa khóa học.'
                    : 'Học viên sẽ bị buộc đăng xuất và không thể đăng nhập vào hệ thống sau khi bị khóa.'
            )
            ->modalSubmitActionLabel('Khóa tài khoản')
            ->form([
                Textarea::make('reason')
                    ->label('Lý do khóa tài khoản (tùy chọn)')
                    ->rows(3)
                    ->maxLength(500)
                    ->placeholder('Nhập lý do khóa tài khoản...'),
            ])
            ->visible(fn (User $record): bool => $record->status === 'active' && $record->id !== auth()->id())
            ->action(fn (User $record, array $data) => self::updateAccount(
                $record,
                fn (UserAccountGovernance $accounts, User $actor) => $accounts->lock($actor, $record, $data['reason'] ?? null),
                $isInstructor ? 'Đã khóa tài khoản giảng viên thành công.' : 'Đã khóa tài khoản thành công.',
                'Không thể khóa tài khoản.',
                $afterAction,
            ));
    }

    public static function unlockAction(
        string $name = 'unlock',
        bool $isInstructor = false,
        ?Closure $afterAction = null,
    ): Action {
        $entityLabel = $isInstructor ? 'giảng viên' : 'học viên';

        return Action::make($name)
            ->label($name === 'unlock' ? 'Mở khóa' : 'Mở khóa tài khoản')
            ->icon('heroicon-o-lock-open')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading("Mở khóa tài khoản {$entityLabel}")
            ->modalDescription(
                $isInstructor
                    ? 'Các quyền thao tác trên khóa học sẽ được khôi phục ngay lập tức.'
                    : 'Tài khoản sẽ được khôi phục trạng thái hoạt động bình thường.'
            )
            ->modalSubmitActionLabel('Mở khóa')
            ->visible(fn (User $record): bool => $record->status === 'locked')
            ->action(fn (User $record) => self::updateAccount(
                $record,
                fn (UserAccountGovernance $accounts, User $actor) => $accounts->unlock($actor, $record),
                $isInstructor ? 'Mở khóa tài khoản giảng viên thành công.' : 'Mở khóa tài khoản học viên thành công.',
                'Không thể mở khóa tài khoản.',
                $afterAction,
            ));
    }

    public static function changeRoleAction(
        string $name = 'changeRole',
        ?Closure $afterAction = null,
    ): Action {
        return Action::make($name)
            ->label('Sửa Role')
            ->icon('heroicon-o-arrows-right-left')
            ->color('warning')
            ->modalHeading('Thay đổi vai trò tài khoản')
            ->modalDescription('Thay đổi vai trò sẽ áp dụng quyền hạn mới cho tài khoản ở lần truy cập tiếp theo.')
            ->modalSubmitActionLabel('Lưu')
            ->visible(fn (User $record): bool => $record->id !== auth()->id())
            ->form([
                Select::make('role')
                    ->label('Vai trò mới')
                    ->options([
                        'student' => 'Học viên',
                        'instructor' => 'Giảng viên',
                        'admin' => 'Quản trị viên',
                    ])
                    ->default(fn (User $record): string => $record->role)
                    ->live()
                    ->required(),
            ])
            ->modalSubmitAction(function (Action $action, User $record, mixed $livewire): Action {
                $mountedAction = collect($livewire->mountedActions ?? [])->last();
                $selectedRole = data_get($mountedAction, 'data.role') ?? $record->role;

                return $action->disabled($selectedRole === $record->role);
            })
            ->action(fn (User $record, array $data) => self::updateAccount(
                $record,
                fn (UserAccountGovernance $accounts, User $actor) => $accounts->changeRole($actor, $record, (string) $data['role']),
                'Cập nhật vai trò thành công.',
                'Không thể cập nhật vai trò.',
                $afterAction,
            ));
    }

    /** @param Closure(UserAccountGovernance, User): void $operation */
    private static function updateAccount(
        User $record,
        Closure $operation,
        string $successMessage,
        string $failureMessage,
        ?Closure $afterAction,
    ): void {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return;
        }

        try {
            $operation(app(UserAccountGovernance::class), $actor);
        } catch (ModelNotFoundException) {
            Notification::make()->title(self::ACCOUNT_NOT_FOUND)->danger()->send();

            return;
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        } catch (PDOException $exception) {
            DatabaseFailure::notify($exception, $failureMessage);

            return;
        }

        Notification::make()->title($successMessage)->success()->send();

        if ($afterAction !== null) {
            $afterAction($record);
        }
    }

    public static function studentDeletionConfirmation(): Checkbox
    {
        return Checkbox::make('confirm_delete')
            ->label('Tôi hiểu và xác nhận muốn xóa tài khoản học viên đã chọn')
            ->accepted()
            ->required()
            ->validationMessages([
                'accepted' => 'Vui lòng tích xác nhận trước khi xóa tài khoản.',
                'required' => 'Vui lòng tích xác nhận trước khi xóa tài khoản.',
            ]);
    }

    public static function deleteStudentAction(string $label = 'Xóa'): DeleteAction
    {
        return DeleteAction::make()
            ->label($label)
            ->modalHeading('Xóa học viên')
            ->modalDescription('Cảnh báo: Thao tác này sẽ xóa tài khoản học viên và không thể hoàn tác. Học viên có lịch sử đơn hàng hoặc khóa học đã ghi danh sẽ không thể xóa.')
            ->modalSubmitActionLabel('Xác nhận xóa')
            ->form([self::studentDeletionConfirmation()])
            ->before(function (User $record, DeleteAction $action): void {
                if (app(UserAccountGovernance::class)->hasStudentDeletionConstraints($record)) {
                    Notification::make()
                        ->title('Không thể xóa do tài khoản có ràng buộc dữ liệu lịch sử.')
                        ->danger()
                        ->send();

                    $action->cancel();
                }
            })
            ->successNotificationTitle('Xóa người dùng thành công.');
    }

    public static function deleteInstructorAction(string $label = 'Xóa'): DeleteAction
    {
        return DeleteAction::make()
            ->label($label)
            ->modalHeading('Xóa giảng viên')
            ->modalDescription('Hành động này không thể hoàn tác. Giảng viên có khóa học đang hoạt động hoặc đang có học viên theo học sẽ không thể xóa.')
            ->before(function (User $record, DeleteAction $action): void {
                if (app(UserAccountGovernance::class)->hasInstructorDeletionConstraints($record)) {
                    Notification::make()
                        ->title('Không thể xóa giảng viên đang có khóa học hoạt động.')
                        ->danger()
                        ->send();

                    $action->cancel();
                }
            })
            ->successNotificationTitle('Xóa giảng viên thành công.');
    }
}
