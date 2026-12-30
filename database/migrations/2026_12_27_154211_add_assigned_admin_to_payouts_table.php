<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE payouts
            DROP CHECK ck_payouts_6,
            ADD assigned_admin_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT fk_payouts_assignee FOREIGN KEY (assigned_admin_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
            ADD CONSTRAINT ck_payouts_assignee CHECK (confirmed_by IS NULL OR confirmed_by = COALESCE(assigned_admin_id, created_by))');
    }

    public function down(): void
    {
        if (DB::table('payouts')->whereNotNull('assigned_admin_id')->exists()) {
            throw new RuntimeException('Không thể xóa thông tin người tiếp nhận lệnh đã bàn giao.');
        }

        DB::statement('ALTER TABLE payouts
            DROP CHECK ck_payouts_assignee,
            DROP FOREIGN KEY fk_payouts_assignee,
            DROP COLUMN assigned_admin_id,
            ADD CONSTRAINT ck_payouts_6 CHECK (confirmed_by IS NULL OR confirmed_by = created_by)');
    }
};
