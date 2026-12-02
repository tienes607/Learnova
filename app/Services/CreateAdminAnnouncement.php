<?php

namespace App\Services;

use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as NotificationSender;
use Illuminate\Support\Str;

class CreateAdminAnnouncement
{
    public function handle(User $actor, string $title, string $message): void
    {
        abort_unless($actor->isActive() && $actor->role === 'admin', 403);

        DB::transaction(function () use ($actor, $title, $message): void {
            $notification = Notification::make()->title($title)->body($message)->toDatabase();
            User::query()->select('id')->chunkById(500, function (Collection $users) use ($notification): void {
                NotificationSender::sendNow($users, $notification);
            });

            DB::table('audit_logs')->insert([
                'actor_id' => $actor->id,
                'subject_user_id' => $actor->id,
                'action' => 'admin.announcement',
                'idempotency_key' => 'announcement-'.Str::uuid(),
                'reason' => trim($title.': '.$message),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
        });
    }
}
