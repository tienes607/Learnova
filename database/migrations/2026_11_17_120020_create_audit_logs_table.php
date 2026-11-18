<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 80);
            $table->string('idempotency_key', 100)->collation('utf8mb4_0900_bin');
            $table->string('correlation_key', 100)->collation('utf8mb4_0900_bin')->nullable();
            $table->unsignedBigInteger('subject_user_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('revision_id')->nullable();
            $table->unsignedBigInteger('submission_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->unsignedBigInteger('enrollment_id')->nullable();
            $table->unsignedBigInteger('grant_id')->nullable();
            $table->unsignedBigInteger('lesson_id')->nullable();
            $table->unsignedBigInteger('review_id')->nullable();
            $table->unsignedBigInteger('report_id')->nullable();
            $table->unsignedBigInteger('policy_id')->nullable();
            $table->unsignedBigInteger('allocation_id')->nullable();
            $table->unsignedBigInteger('adjustment_id')->nullable();
            $table->unsignedBigInteger('payout_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('reason')->nullable();
            $table->string('evidence_key', 1024)->collation('utf8mb4_0900_bin')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['idempotency_key'], 'uq_audit_logs_1');
            $table->index(['action', 'occurred_at'], 'ix_audit_logs_2');
            $table->index(['course_id', 'occurred_at'], 'ix_audit_logs_3');
            $table->index(['actor_id', 'occurred_at'], 'ix_audit_logs_4');
            $table->index(['correlation_key'], 'ix_audit_logs_5');
            $table->foreign(['actor_id'], 'fk_audit_logs_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['subject_user_id'], 'fk_audit_logs_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['category_id'], 'fk_audit_logs_3')->references(['id'])->on('categories')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_audit_logs_4')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['revision_id'], 'fk_audit_logs_5')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['submission_id'], 'fk_audit_logs_6')->references(['id'])->on('course_submissions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['order_id'], 'fk_audit_logs_7')->references(['id'])->on('orders')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['payment_id'], 'fk_audit_logs_8')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['notification_id'], 'fk_audit_logs_9')->references(['id'])->on('payment_notifications')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['enrollment_id'], 'fk_audit_logs_10')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['grant_id'], 'fk_audit_logs_11')->references(['id'])->on('enrollment_grants')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['lesson_id'], 'fk_audit_logs_12')->references(['id'])->on('lessons')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['review_id'], 'fk_audit_logs_13')->references(['id'])->on('reviews')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['report_id'], 'fk_audit_logs_14')->references(['id'])->on('review_reports')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['policy_id'], 'fk_audit_logs_15')->references(['id'])->on('revenue_policies')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['allocation_id'], 'fk_audit_logs_16')->references(['id'])->on('revenue_allocations')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['adjustment_id'], 'fk_audit_logs_17')->references(['id'])->on('financial_adjustments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['payout_id'], 'fk_audit_logs_18')->references(['id'])->on('payouts')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE audit_logs ADD CONSTRAINT ck_audit_logs_1 CHECK (CHAR_LENGTH(TRIM(action)) > 0), ADD CONSTRAINT ck_audit_logs_2 CHECK (subject_user_id IS NOT NULL OR category_id IS NOT NULL OR course_id IS NOT NULL OR revision_id IS NOT NULL OR submission_id IS NOT NULL OR order_id IS NOT NULL OR payment_id IS NOT NULL OR notification_id IS NOT NULL OR enrollment_id IS NOT NULL OR grant_id IS NOT NULL OR lesson_id IS NOT NULL OR review_id IS NOT NULL OR report_id IS NOT NULL OR policy_id IS NOT NULL OR allocation_id IS NOT NULL OR adjustment_id IS NOT NULL OR payout_id IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
