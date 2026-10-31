<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lesson_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lesson_id');
            $table->string('kind', 100);
            $table->string('storage_disk');
            $table->string('object_key');
            $table->string('object_version')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('course_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('submitted_by');
            $table->string('status', 100);
            $table->dateTime('submitted_at');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('revision_id');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->unique('revision_id', 'uq_course_submissions_revision_id');
        });

        Schema::create('course_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedInteger('version_no');
            $table->unsignedInteger('source_edit_version');
            $table->string('title');
            $table->unsignedBigInteger('category_id');
            $table->string('level', 100);
            $table->string('thumbnail')->nullable();
            $table->json('content_snapshot');
            $table->char('snapshot_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['course_id', 'id'], 'uq_course_revisions_course_id_id');
        });

        Schema::create('enrollment_grants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('source', 100);
            $table->string('source_key');
            $table->dateTime('granted_at');
            $table->unsignedBigInteger('granted_revision_id');
            $table->dateTime('created_at')->useCurrent();

            $table->unique('enrollment_id', 'uq_enrollment_grants_enrollment_id');
            $table->unique('payment_id', 'uq_enrollment_grants_payment_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('provider', 100);
            $table->string('environment', 100);
            $table->string('merchant_account');
            $table->string('request_id');
            $table->string('provider_order_id')->nullable();
            $table->string('provider_transaction_id')->nullable();
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3);
            $table->string('status', 100);
            $table->string('result_code', 100)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('succeeded_at')->nullable();
            $table->dateTime('provider_paid_at')->nullable();
            $table->string('verification_source', 100)->nullable();
            $table->string('reconciliation_status', 100);
            $table->dateTime('next_reconcile_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('payment_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('provider', 100);
            $table->string('environment', 100);
            $table->string('merchant_account');
            $table->char('delivery_key', 64);
            $table->string('source', 100);
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->string('verification_status', 100);
            $table->string('processing_status', 100);
            $table->dateTime('received_at');
            $table->dateTime('processed_at')->nullable();
            $table->text('error_reason')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('revenue_policies', function (Blueprint $table) {
            $table->id();
            $table->string('version');
            $table->dateTime('effective_from');
            $table->dateTime('effective_to')->nullable();
            $table->decimal('instructor_rate', 9, 6);
            $table->string('basis_rule', 100);
            $table->string('fee_rule', 100);
            $table->string('rounding_rule', 100);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('waiting_period_days');
            $table->string('eligibility_basis', 100);
            $table->dateTime('created_at')->useCurrent();

            $table->unique('version', 'uq_revenue_policies_version');
        });

        Schema::create('revenue_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('instructor_id');
            $table->unsignedBigInteger('policy_id');
            $table->decimal('basis_amount', 18, 2);
            $table->decimal('gateway_fee_amount', 18, 2)->nullable();
            $table->decimal('instructor_rate', 9, 6);
            $table->decimal('instructor_amount', 18, 2);
            $table->decimal('platform_amount', 18, 2);
            $table->decimal('rounding_delta', 18, 2);
            $table->char('currency', 3);
            $table->dateTime('recognized_at');
            $table->dateTime('eligible_at');
            $table->dateTime('created_at')->useCurrent();

            $table->unique('payment_id', 'uq_revenue_allocations_payment_id');
        });

        Schema::create('financial_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('allocation_id');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->string('idempotency_key');
            $table->string('kind', 100);
            $table->decimal('instructor_delta', 18, 2);
            $table->decimal('platform_delta', 18, 2);
            $table->decimal('basis_delta', 18, 2);
            $table->decimal('gateway_fee_delta', 18, 2);
            $table->text('reason');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('effective_at');
            $table->string('evidence_key')->nullable();
            $table->char('evidence_hash', 64)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->unique('reverses_id', 'uq_financial_adjustments_reverses_id');
            $table->unique('idempotency_key', 'uq_financial_adjustments_idempotency_key');
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('instructor_id');
            $table->char('currency', 3);
            $table->string('environment', 100);
            $table->string('payout_number');
            $table->string('idempotency_key');
            $table->decimal('amount', 18, 2);
            $table->string('method', 100);
            $table->string('channel_account')->nullable();
            $table->string('external_reference')->nullable();
            $table->text('destination_snapshot')->nullable();
            $table->string('status', 100);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->string('evidence_key')->nullable();
            $table->text('failure_reason')->nullable();
            $table->char('evidence_hash', 64)->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->unique('payout_number', 'uq_payouts_payout_number');
            $table->unique('idempotency_key', 'uq_payouts_idempotency_key');
        });

        Schema::create('payout_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payout_id');
            $table->unsignedBigInteger('allocation_id');
            $table->decimal('amount', 18, 2);
            $table->dateTime('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('event_kind', 100);
            $table->string('action', 100);
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('submission_id')->nullable();
            $table->unsignedBigInteger('enrollment_id')->nullable();
            $table->unsignedBigInteger('lesson_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('payout_id')->nullable();
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->unsignedInteger('position_seconds')->nullable();
            $table->text('reason')->nullable();
            $table->string('evidence_key')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->string('correlation_key')->nullable();
            $table->dateTime('occurred_at');
            $table->unsignedBigInteger('revision_id')->nullable();
            $table->unsignedBigInteger('grant_id')->nullable();
            $table->unsignedBigInteger('allocation_id')->nullable();
            $table->unsignedBigInteger('adjustment_id')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->unique('idempotency_key', 'uq_audit_logs_idempotency_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('payout_items');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('financial_adjustments');
        Schema::dropIfExists('revenue_allocations');
        Schema::dropIfExists('revenue_policies');
        Schema::dropIfExists('payment_notifications');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('enrollment_grants');
        Schema::dropIfExists('course_revisions');
        Schema::dropIfExists('course_submissions');
        Schema::dropIfExists('lesson_assets');
    }
};
