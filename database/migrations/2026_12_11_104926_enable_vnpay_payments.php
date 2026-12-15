<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payments DROP CHECK ck_payments_1,
            ALTER COLUMN provider SET DEFAULT 'vnpay',
            ADD CONSTRAINT ck_payments_provider CHECK (provider IN ('vnpay', 'momo'))");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE payments DROP CHECK ck_payments_provider,
            ALTER COLUMN provider SET DEFAULT 'momo',
            ADD CONSTRAINT ck_payments_1 CHECK (provider = 'momo')");
    }
};
