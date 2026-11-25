<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('provider', 24)->default('momo');
            $table->string('environment', 24);
            $table->string('merchant_account', 64)->collation('utf8mb4_0900_bin');
            $table->string('request_id', 100)->collation('utf8mb4_0900_bin');
            $table->string('provider_order_id', 200)->collation('utf8mb4_0900_bin');
            $table->string('provider_transaction_id', 100)->collation('utf8mb4_0900_bin')->nullable();
            $table->decimal('amount', 19, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('status', 24)->default('pending');
            $table->string('result_code', 30)->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->dateTime('succeeded_at', 6)->nullable();
            $table->dateTime('provider_paid_at', 6)->nullable();
            $table->string('verification_source', 24)->nullable();
            $table->string('reconciliation_status', 24)->default('none');
            $table->dateTime('next_reconcile_at', 6)->nullable();
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->dateTime('reconciled_at', 6)->nullable();
            $table->string('reconciliation_outcome', 40)->nullable();
            $table->string('reconciliation_reference', 200)->collation('utf8mb4_0900_bin')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['provider', 'environment', 'merchant_account', 'request_id'], 'uq_payments_1');
            $table->unique(['provider', 'environment', 'merchant_account', 'provider_order_id'], 'uq_payments_2');
            $table->unique(['provider', 'environment', 'merchant_account', 'provider_transaction_id'], 'uq_payments_3');
            $table->unique(['order_id', 'id'], 'uq_payments_4');
            $table->index(['order_id', 'status'], 'ix_payments_5');
            $table->index(['environment', 'status', 'succeeded_at'], 'ix_payments_6');
            $table->index(['reconciliation_status', 'next_reconcile_at'], 'ix_payments_7');
            $table->foreign(['order_id'], 'fk_payments_1')->references(['id'])->on('orders')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['reconciled_by'], 'fk_payments_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT ck_payments_1 CHECK (provider IN (\'momo\')), ADD CONSTRAINT ck_payments_2 CHECK (environment IN (\'sandbox\',\'production\')), ADD CONSTRAINT ck_payments_3 CHECK (MOD(amount, 1) = 0 AND amount > 0), ADD CONSTRAINT ck_payments_4 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_payments_5 CHECK (status IN (\'pending\',\'processing\',\'unknown\',\'succeeded\',\'failed\')), ADD CONSTRAINT ck_payments_6 CHECK (verification_source IS NULL OR verification_source IN (\'ipn\',\'query\',\'reconciliation\')), ADD CONSTRAINT ck_payments_7 CHECK (reconciliation_status IN (\'none\',\'required\',\'resolved\')), ADD CONSTRAINT ck_payments_8 CHECK (status <> \'succeeded\' OR (verified_at IS NOT NULL AND succeeded_at IS NOT NULL AND provider_transaction_id IS NOT NULL AND verification_source IS NOT NULL)), ADD CONSTRAINT ck_payments_9 CHECK ((reconciliation_status = \'resolved\' AND reconciled_by IS NOT NULL AND reconciled_at IS NOT NULL AND reconciliation_outcome IS NOT NULL AND reconciliation_reference IS NOT NULL) OR (reconciliation_status <> \'resolved\' AND reconciled_by IS NULL AND reconciled_at IS NULL AND reconciliation_outcome IS NULL AND reconciliation_reference IS NULL)), ADD CONSTRAINT ck_payments_10 CHECK (reconciliation_outcome IS NULL OR reconciliation_outcome IN (\'settled\',\'confirmed_failed\',\'duplicate_resolved_external\',\'reversal_resolved_external\',\'no_change\'))');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
