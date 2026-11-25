<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_adjustments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('allocation_id');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->string('idempotency_key', 100)->collation('utf8mb4_0900_bin');
            $table->string('kind', 24);
            $table->decimal('instructor_delta', 19, 2);
            $table->decimal('platform_delta', 19, 2);
            $table->decimal('basis_delta', 19, 2);
            $table->decimal('gateway_fee_delta', 19, 2);
            $table->text('reason');
            $table->unsignedBigInteger('approved_by');
            $table->dateTime('approved_at', 6);
            $table->dateTime('effective_at', 6);
            $table->string('evidence_key', 1024)->collation('utf8mb4_0900_bin');
            $table->char('evidence_hash', 64)->collation('utf8mb4_0900_bin');
            $table->dateTime('created_at', 6);
            $table->unique(['reverses_id'], 'uq_financial_adjustments_1');
            $table->unique(['idempotency_key'], 'uq_financial_adjustments_2');
            $table->index(['allocation_id', 'effective_at'], 'ix_financial_adjustments_3');
            $table->foreign(['allocation_id'], 'fk_financial_adjustments_1')->references(['id'])->on('revenue_allocations')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['reverses_id'], 'fk_financial_adjustments_2')->references(['id'])->on('financial_adjustments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['approved_by'], 'fk_financial_adjustments_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE financial_adjustments ADD CONSTRAINT ck_financial_adjustments_1 CHECK (kind IN (\'manual\',\'reversal\',\'gateway_fee_confirmation\')), ADD CONSTRAINT ck_financial_adjustments_2 CHECK (MOD(instructor_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_3 CHECK (MOD(platform_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_4 CHECK (MOD(basis_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_5 CHECK (MOD(gateway_fee_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_6 CHECK (instructor_delta + platform_delta = basis_delta), ADD CONSTRAINT ck_financial_adjustments_7 CHECK ((kind = \'reversal\' AND reverses_id IS NOT NULL) OR (kind <> \'reversal\' AND reverses_id IS NULL)), ADD CONSTRAINT ck_financial_adjustments_8 CHECK (CHAR_LENGTH(TRIM(reason)) > 0), ADD CONSTRAINT ck_financial_adjustments_9 CHECK (kind <> \'gateway_fee_confirmation\' OR (instructor_delta = 0 AND platform_delta = 0 AND basis_delta = 0 AND gateway_fee_delta >= 0))');
        DB::unprepared('CREATE TRIGGER adjustments_no_self_insert AFTER INSERT ON financial_adjustments FOR EACH ROW BEGIN IF NEW.reverses_id = NEW.id THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'An adjustment cannot reverse itself\'; END IF; END');
        DB::unprepared('CREATE TRIGGER adjustments_no_self_update BEFORE UPDATE ON financial_adjustments FOR EACH ROW BEGIN IF NEW.reverses_id = NEW.id THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'An adjustment cannot reverse itself\'; END IF; END');
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_adjustments');
    }
};
