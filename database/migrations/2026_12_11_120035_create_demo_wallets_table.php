<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_wallets', function (Blueprint $table): void {
            $table->string('code', 40)->primary();
            $table->foreignId('instructor_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
        });
        DB::table('demo_wallets')->insert(['code' => 'LEARNOVA-DEMO']);

        DB::statement("ALTER TABLE payouts DROP CHECK ck_payouts_4, DROP CHECK ck_payouts_9,
            ADD CONSTRAINT ck_payouts_method CHECK (method = 'manual_bank_transfer'
                OR (method = 'demo_wallet' AND environment = 'sandbox' AND channel_account = 'LEARNOVA-DEMO')),
            ADD CONSTRAINT ck_payouts_confirmation CHECK (status <> 'succeeded' OR (
                confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL AND paid_at IS NOT NULL
                AND external_reference IS NOT NULL AND CHAR_LENGTH(TRIM(external_reference)) > 0
                AND (method = 'demo_wallet' OR (evidence_key IS NOT NULL AND evidence_hash IS NOT NULL))))");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE payouts DROP CHECK ck_payouts_method, DROP CHECK ck_payouts_confirmation,
            ADD CONSTRAINT ck_payouts_4 CHECK (method = 'manual_bank_transfer'),
            ADD CONSTRAINT ck_payouts_9 CHECK (status <> 'succeeded' OR (
                confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL AND paid_at IS NOT NULL
                AND external_reference IS NOT NULL AND CHAR_LENGTH(TRIM(external_reference)) > 0
                AND evidence_key IS NOT NULL AND evidence_hash IS NOT NULL))");
        Schema::dropIfExists('demo_wallets');
    }
};
