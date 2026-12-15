<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenue_policies', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedInteger('version');
            $table->dateTime('effective_from', 6);
            $table->dateTime('effective_to', 6)->nullable();
            $table->decimal('instructor_rate', 9, 6);
            $table->string('basis_rule', 50);
            $table->string('fee_bearer', 24);
            $table->string('fee_rule', 50);
            $table->string('rounding_rule', 50);
            $table->unsignedInteger('waiting_period_days');
            $table->string('eligibility_basis', 24);
            $table->unsignedBigInteger('approved_by');
            $table->dateTime('approved_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['version'], 'uq_revenue_policies_1');
            $table->index(['effective_from', 'effective_to'], 'ix_revenue_policies_2');
            $table->foreign(['approved_by'], 'fk_revenue_policies_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE revenue_policies ADD CONSTRAINT ck_revenue_policies_1 CHECK (basis_rule IN (\'net_paid_before_gateway_fee\')), ADD CONSTRAINT ck_revenue_policies_2 CHECK (fee_bearer IN (\'platform\')), ADD CONSTRAINT ck_revenue_policies_3 CHECK (fee_rule IN (\'platform_absorbs_gateway_fee\')), ADD CONSTRAINT ck_revenue_policies_4 CHECK (rounding_rule IN (\'half_up_instructor_remainder_platform\')), ADD CONSTRAINT ck_revenue_policies_5 CHECK (eligibility_basis IN (\'payment_verified_at\')), ADD CONSTRAINT ck_revenue_policies_6 CHECK (version >= 1), ADD CONSTRAINT ck_revenue_policies_7 CHECK (instructor_rate BETWEEN 0 AND 1), ADD CONSTRAINT ck_revenue_policies_8 CHECK (effective_to IS NULL OR effective_to > effective_from)');
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_policies');
    }
};
