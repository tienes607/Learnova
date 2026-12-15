<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('instructor_id');
            $table->char('currency', 3)->default('VND');
            $table->string('environment', 24);
            $table->string('payout_number', 50)->collation('utf8mb4_0900_bin');
            $table->string('idempotency_key', 100)->collation('utf8mb4_0900_bin');
            $table->decimal('amount', 19, 2);
            $table->string('method', 40)->default('manual_bank_transfer');
            $table->string('channel_account', 100)->collation('utf8mb4_0900_bin');
            $table->string('external_reference', 200)->collation('utf8mb4_0900_bin')->nullable();
            $table->text('destination_snapshot');
            $table->string('status', 24)->default('requested');
            $table->unsignedBigInteger('created_by');
            $table->dateTime('approved_at', 6)->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->dateTime('confirmed_at', 6)->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->string('evidence_key', 1024)->collation('utf8mb4_0900_bin')->nullable();
            $table->char('evidence_hash', 64)->collation('utf8mb4_0900_bin')->nullable();
            $table->text('failure_reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['payout_number'], 'uq_payouts_1');
            $table->unique(['idempotency_key'], 'uq_payouts_2');
            $table->unique(['environment', 'method', 'channel_account', 'external_reference'], 'uq_payouts_3');
            $table->index(['instructor_id', 'environment', 'currency', 'status', 'created_at'], 'ix_payouts_4');
            $table->foreign(['instructor_id'], 'fk_payouts_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['created_by'], 'fk_payouts_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['confirmed_by'], 'fk_payouts_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payouts ADD CONSTRAINT ck_payouts_1 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_payouts_2 CHECK (environment IN (\'sandbox\',\'production\')), ADD CONSTRAINT ck_payouts_3 CHECK (MOD(amount, 1) = 0 AND amount > 0), ADD CONSTRAINT ck_payouts_4 CHECK (method IN (\'manual_bank_transfer\')), ADD CONSTRAINT ck_payouts_5 CHECK (status IN (\'requested\',\'processing\',\'unknown\',\'succeeded\',\'failed\',\'cancelled\')), ADD CONSTRAINT ck_payouts_6 CHECK (confirmed_by IS NULL OR confirmed_by = created_by), ADD CONSTRAINT ck_payouts_7 CHECK (status NOT IN (\'processing\',\'unknown\',\'succeeded\') OR approved_at IS NOT NULL), ADD CONSTRAINT ck_payouts_8 CHECK ((confirmed_by IS NULL AND confirmed_at IS NULL) OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL)), ADD CONSTRAINT ck_payouts_9 CHECK (status <> \'succeeded\' OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL AND paid_at IS NOT NULL AND external_reference IS NOT NULL AND CHAR_LENGTH(TRIM(external_reference)) > 0 AND evidence_key IS NOT NULL AND evidence_hash IS NOT NULL)), ADD CONSTRAINT ck_payouts_10 CHECK (status = \'succeeded\' OR paid_at IS NULL), ADD CONSTRAINT ck_payouts_11 CHECK (status NOT IN (\'failed\',\'cancelled\') OR (failure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(failure_reason)) > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
