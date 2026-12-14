<?php

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use PDOException;

class DatabaseFailure
{
    private const MYSQL_LOCK_WAIT_TIMEOUT = 1205;

    private const MYSQL_QUERY_TIMEOUT = 3024;

    public static function report(PDOException $exception): string
    {
        report($exception);

        return match ($exception->errorInfo[1] ?? null) {
            self::MYSQL_LOCK_WAIT_TIMEOUT, self::MYSQL_QUERY_TIMEOUT => 'Truy vấn quá thời gian phản hồi. Vui lòng tải lại.',
            default => 'Vui lòng kiểm tra kết nối và tải lại trang.',
        };
    }

    public static function notify(PDOException $exception, string $title): void
    {
        Notification::make()
            ->title($title)
            ->body(self::report($exception))
            ->danger()
            ->send();
    }
}
