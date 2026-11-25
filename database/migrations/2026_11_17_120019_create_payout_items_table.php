<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('payout_id');
            $table->unsignedBigInteger('allocation_id');
            $table->decimal('amount', 19, 2);
            $table->dateTime('created_at', 6);
            $table->unique(['payout_id', 'allocation_id'], 'uq_payout_items_1');
            $table->foreign(['payout_id'], 'fk_payout_items_1')->references(['id'])->on('payouts')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['allocation_id'], 'fk_payout_items_2')->references(['id'])->on('revenue_allocations')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payout_items ADD CONSTRAINT ck_payout_items_1 CHECK (MOD(amount, 1) = 0 AND amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_items');
    }
};
