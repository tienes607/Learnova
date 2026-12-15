<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_notifications', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('provider', 24)->collation('utf8mb4_0900_bin');
            $table->string('environment', 24);
            $table->string('merchant_account', 64)->collation('utf8mb4_0900_bin');
            $table->char('delivery_key', 64)->collation('utf8mb4_0900_bin');
            $table->string('source', 24);
            $table->json('payload');
            $table->char('payload_hash', 64)->collation('utf8mb4_0900_bin');
            $table->string('verification_status', 24)->default('received');
            $table->string('processing_status', 24)->default('pending');
            $table->dateTime('received_at', 6);
            $table->dateTime('processed_at', 6)->nullable();
            $table->text('error_reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['provider', 'environment', 'merchant_account', 'delivery_key'], 'uq_payment_notifications_1');
            $table->index(['processing_status', 'received_at'], 'ix_payment_notifications_2');
            $table->index(['payment_id', 'received_at'], 'ix_payment_notifications_3');
            $table->foreign(['payment_id'], 'fk_payment_notifications_1')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payment_notifications ADD CONSTRAINT ck_payment_notifications_1 CHECK (environment IN (\'sandbox\',\'production\')), ADD CONSTRAINT ck_payment_notifications_2 CHECK (source IN (\'ipn\',\'query\',\'reconciliation\')), ADD CONSTRAINT ck_payment_notifications_3 CHECK (verification_status IN (\'received\',\'valid\',\'invalid\')), ADD CONSTRAINT ck_payment_notifications_4 CHECK (processing_status IN (\'pending\',\'applied\',\'rejected\')), ADD CONSTRAINT ck_payment_notifications_5 CHECK (processing_status <> \'applied\' OR (verification_status = \'valid\' AND payment_id IS NOT NULL AND processed_at IS NOT NULL)), ADD CONSTRAINT ck_payment_notifications_6 CHECK ((processing_status = \'pending\' AND processed_at IS NULL) OR (processing_status IN (\'applied\',\'rejected\') AND processed_at IS NOT NULL)), ADD CONSTRAINT ck_payment_notifications_7 CHECK (processing_status <> \'rejected\' OR (error_reason IS NOT NULL AND CHAR_LENGTH(TRIM(error_reason)) > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_notifications');
    }
};
