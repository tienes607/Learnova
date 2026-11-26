<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateAdminAnnouncement
{
    public function handle(User $actor, string $title, string $message): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id,
            'action' => 'admin.announcement',
            'idempotency_key' => 'announcement-'.Str::uuid(),
            'reason' => trim($title.': '.$message),
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
