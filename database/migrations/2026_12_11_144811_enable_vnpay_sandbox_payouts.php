<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payouts ADD COLUMN vnpay_checkout_url TEXT NULL,
            DROP CHECK ck_payouts_method, DROP CHECK ck_payouts_confirmation,
            ADD CONSTRAINT ck_payouts_method_vnpay CHECK (method = 'manual_bank_transfer'
                OR (method = 'demo_wallet' AND environment = 'sandbox' AND channel_account = 'LEARNOVA-DEMO')
                OR (method = 'vnpay_sandbox' AND environment = 'sandbox')),
            ADD CONSTRAINT ck_payouts_confirmation_vnpay CHECK (status <> 'succeeded' OR (
                confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL AND paid_at IS NOT NULL
                AND external_reference IS NOT NULL AND CHAR_LENGTH(TRIM(external_reference)) > 0
                AND (method <> 'manual_bank_transfer' OR (evidence_key IS NOT NULL AND evidence_hash IS NOT NULL))))");
        DB::statement("ALTER TABLE payment_notifications ADD COLUMN payout_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT fk_notifications_payout FOREIGN KEY (payout_id) REFERENCES payouts(id),
            DROP CHECK ck_payment_notifications_5,
            ADD CONSTRAINT ck_notifications_applied_target CHECK (processing_status <> 'applied' OR
                (verification_status = 'valid' AND processed_at IS NOT NULL AND ((payment_id IS NULL) <> (payout_id IS NULL))))");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE payouts DROP CHECK ck_payouts_method_vnpay, DROP CHECK ck_payouts_confirmation_vnpay,
            ADD CONSTRAINT ck_payouts_method CHECK (method = 'manual_bank_transfer'
                OR (method = 'demo_wallet' AND environment = 'sandbox' AND channel_account = 'LEARNOVA-DEMO')),
            ADD CONSTRAINT ck_payouts_confirmation CHECK (status <> 'succeeded' OR (
                confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL AND paid_at IS NOT NULL
                AND external_reference IS NOT NULL AND CHAR_LENGTH(TRIM(external_reference)) > 0
                AND (method = 'demo_wallet' OR (evidence_key IS NOT NULL AND evidence_hash IS NOT NULL)))),
            DROP COLUMN vnpay_checkout_url");
        DB::statement("ALTER TABLE payment_notifications DROP FOREIGN KEY fk_notifications_payout,
            DROP CHECK ck_notifications_applied_target, DROP COLUMN payout_id,
            ADD CONSTRAINT ck_payment_notifications_5 CHECK (processing_status <> 'applied' OR
                (verification_status = 'valid' AND payment_id IS NOT NULL AND processed_at IS NOT NULL))");
    }
};
