<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenue_allocations', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('instructor_id');
            $table->unsignedBigInteger('policy_id');
            $table->decimal('basis_amount', 19, 2);
            $table->decimal('gateway_fee_amount', 19, 2)->nullable();
            $table->decimal('instructor_rate', 9, 6);
            $table->decimal('instructor_amount', 19, 2);
            $table->decimal('platform_amount', 19, 2);
            $table->decimal('rounding_delta', 19, 6);
            $table->char('currency', 3)->default('VND');
            $table->dateTime('recognized_at', 6);
            $table->dateTime('eligible_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['payment_id'], 'uq_revenue_allocations_1');
            $table->index(['instructor_id', 'currency', 'eligible_at'], 'ix_revenue_allocations_2');
            $table->foreign(['payment_id'], 'fk_revenue_allocations_1')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['instructor_id'], 'fk_revenue_allocations_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['policy_id'], 'fk_revenue_allocations_3')->references(['id'])->on('revenue_policies')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE revenue_allocations ADD CONSTRAINT ck_revenue_allocations_1 CHECK (MOD(basis_amount, 1) = 0 AND basis_amount > 0), ADD CONSTRAINT ck_revenue_allocations_2 CHECK (gateway_fee_amount IS NULL OR (MOD(gateway_fee_amount, 1) = 0 AND gateway_fee_amount >= 0)), ADD CONSTRAINT ck_revenue_allocations_3 CHECK (MOD(instructor_amount, 1) = 0 AND instructor_amount >= 0), ADD CONSTRAINT ck_revenue_allocations_4 CHECK (MOD(platform_amount, 1) = 0 AND platform_amount >= 0), ADD CONSTRAINT ck_revenue_allocations_5 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_revenue_allocations_6 CHECK (instructor_rate BETWEEN 0 AND 1), ADD CONSTRAINT ck_revenue_allocations_7 CHECK (instructor_amount + platform_amount = basis_amount), ADD CONSTRAINT ck_revenue_allocations_8 CHECK (instructor_amount = ROUND(basis_amount * instructor_rate, 0)), ADD CONSTRAINT ck_revenue_allocations_9 CHECK (rounding_delta = instructor_amount - basis_amount * instructor_rate)');
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_allocations');
    }
};
