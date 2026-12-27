<?php

namespace App\Filament\Support;

use App\Services\UserAccountGovernance;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use PDOException;

trait UpdatesUserProfiles
{
    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(UserAccountGovernance::class)->updateProfile(auth()->user(), $record, $data);
        } catch (ModelNotFoundException) {
            Notification::make()->title(UserAccountActions::ACCOUNT_NOT_FOUND)->danger()->send();
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        } catch (PDOException $exception) {
            DatabaseFailure::notify($exception, 'Không thể cập nhật tài khoản.');
        }

        $this->halt(shouldRollbackDatabaseTransaction: true);
    }
}
