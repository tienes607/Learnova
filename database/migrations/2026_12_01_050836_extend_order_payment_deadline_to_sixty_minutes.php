<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->setPaymentWindow(60);
    }

    public function down(): void
    {
        $this->setPaymentWindow(30);
    }

    /**
     * MySQL commits each ALTER separately. The write lock covers the backfill,
     * and the intermediate check accepts either deadline if the migration is retried.
     */
    private function setPaymentWindow(int $minutes): void
    {
        $deadline = "DATE_ADD(created_at, INTERVAL {$minutes} MINUTE)";

        DB::statement('LOCK TABLES orders WRITE');

        try {
            DB::statement('ALTER TABLE orders DROP CHECK ck_orders_8,
                ADD CONSTRAINT ck_orders_8 CHECK (expires_at IN (
                    DATE_ADD(created_at, INTERVAL 30 MINUTE), DATE_ADD(created_at, INTERVAL 60 MINUTE)
                ))');
            DB::update("UPDATE orders SET expires_at = {$deadline} WHERE expires_at <> {$deadline}");
            DB::statement("ALTER TABLE orders DROP CHECK ck_orders_8,
                ADD CONSTRAINT ck_orders_8 CHECK (expires_at = {$deadline})");
        } finally {
            DB::statement('UNLOCK TABLES');
        }
    }
};
