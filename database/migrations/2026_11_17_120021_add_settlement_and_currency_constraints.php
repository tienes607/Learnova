<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreign(['id', 'settled_payment_id'], 'fk_orders_settled_payment')->references(['order_id', 'id'])->on('payments')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE courses ADD CONSTRAINT ck_courses_currency CHECK (BINARY currency = BINARY 'VND')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE courses DROP CHECK ck_courses_currency');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign('fk_orders_settled_payment');
        });
    }
};
