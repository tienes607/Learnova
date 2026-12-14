<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE revenue_policies
            DROP CHECK ck_revenue_policies_1, DROP CHECK ck_revenue_policies_2, DROP CHECK ck_revenue_policies_3,
            ADD gateway_fee_rate DECIMAL(9,6) NOT NULL DEFAULT 0,
            ADD CONSTRAINT ck_policy_gateway_rate CHECK (gateway_fee_rate BETWEEN 0 AND 1),
            ADD CONSTRAINT ck_policy_gateway_terms CHECK (
                (basis_rule = 'net_paid_before_gateway_fee' AND fee_bearer = 'platform' AND fee_rule = 'platform_absorbs_gateway_fee')
                OR (basis_rule = 'net_paid_after_gateway_fee' AND fee_bearer = 'shared' AND fee_rule = 'deduct_before_split')
            )");

        DB::statement('ALTER TABLE revenue_allocations
            DROP CHECK ck_revenue_allocations_7, DROP CHECK ck_revenue_allocations_8, DROP CHECK ck_revenue_allocations_9,
            ADD fee_before_split DECIMAL(19,2) NOT NULL DEFAULT 0,
            ADD CONSTRAINT ck_allocation_fee CHECK (fee_before_split = 0 OR fee_before_split = COALESCE(gateway_fee_amount, 0)),
            ADD CONSTRAINT ck_allocation_total CHECK (instructor_amount + platform_amount + fee_before_split = basis_amount),
            ADD CONSTRAINT ck_allocation_share CHECK (instructor_amount = ROUND((basis_amount - fee_before_split) * instructor_rate, 0)),
            ADD CONSTRAINT ck_allocation_rounding CHECK (rounding_delta = instructor_amount - (basis_amount - fee_before_split) * instructor_rate)');
    }

    public function down(): void
    {
        if (DB::table('revenue_policies')->where('gateway_fee_rate', '>', 0)->orWhere('fee_rule', 'deduct_before_split')->exists()) {
            throw new RuntimeException('Không thể bỏ quy tắc phí đã được sử dụng.');
        }

        DB::statement('ALTER TABLE revenue_allocations
            DROP CHECK ck_allocation_fee, DROP CHECK ck_allocation_total, DROP CHECK ck_allocation_share, DROP CHECK ck_allocation_rounding,
            DROP COLUMN fee_before_split,
            ADD CONSTRAINT ck_revenue_allocations_7 CHECK (instructor_amount + platform_amount = basis_amount),
            ADD CONSTRAINT ck_revenue_allocations_8 CHECK (instructor_amount = ROUND(basis_amount * instructor_rate, 0)),
            ADD CONSTRAINT ck_revenue_allocations_9 CHECK (rounding_delta = instructor_amount - basis_amount * instructor_rate)');
        DB::statement("ALTER TABLE revenue_policies
            DROP CHECK ck_policy_gateway_rate, DROP CHECK ck_policy_gateway_terms, DROP COLUMN gateway_fee_rate,
            ADD CONSTRAINT ck_revenue_policies_1 CHECK (basis_rule = 'net_paid_before_gateway_fee'),
            ADD CONSTRAINT ck_revenue_policies_2 CHECK (fee_bearer = 'platform'),
            ADD CONSTRAINT ck_revenue_policies_3 CHECK (fee_rule = 'platform_absorbs_gateway_fee')");
    }
};
