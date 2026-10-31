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
        foreach ($this->foreignKeys() as $tableName => $foreignKeys) {
            Schema::table($tableName, function (Blueprint $table) use ($foreignKeys): void {
                foreach ($foreignKeys as $foreignKey) {
                    $table->foreign($foreignKey['columns'], $foreignKey['name'])
                        ->references($foreignKey['referenced_columns'])
                        ->on($foreignKey['referenced_table'])
                        ->onDelete($foreignKey['on_delete'])
                        ->onUpdate('restrict');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse($this->foreignKeys(), true) as $tableName => $foreignKeys) {
            Schema::table($tableName, function (Blueprint $table) use ($foreignKeys): void {
                foreach ($foreignKeys as $foreignKey) {
                    $table->dropForeign($foreignKey['name']);
                }
            });
        }
    }

    /**
     * @return array<string, list<array{name: string, columns: list<string>, referenced_table: string, referenced_columns: list<string>, on_delete: string}>>
     */
    private function foreignKeys(): array
    {
        return [
            'sessions' => [
                ['name' => 'fk_sessions_user_id', 'columns' => ['user_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'categories' => [
                ['name' => 'fk_categories_parent_id', 'columns' => ['parent_id'], 'referenced_table' => 'categories', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'courses' => [
                ['name' => 'fk_courses_instructor_id', 'columns' => ['instructor_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_courses_category_id', 'columns' => ['category_id'], 'referenced_table' => 'categories', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_courses_published_revision_same_course', 'columns' => ['id', 'published_revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['course_id', 'id'], 'on_delete' => 'restrict'],
            ],
            'sections' => [
                ['name' => 'fk_sections_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'lessons' => [
                ['name' => 'fk_lessons_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_lessons_section_same_course', 'columns' => ['section_id', 'course_id'], 'referenced_table' => 'sections', 'referenced_columns' => ['id', 'course_id'], 'on_delete' => 'restrict'],
            ],
            'lesson_assets' => [
                ['name' => 'fk_lesson_assets_lesson_id', 'columns' => ['lesson_id'], 'referenced_table' => 'lessons', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'course_submissions' => [
                ['name' => 'fk_course_submissions_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_course_submissions_submitted_by', 'columns' => ['submitted_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_course_submissions_reviewed_by', 'columns' => ['reviewed_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_submissions_revision_same_course', 'columns' => ['course_id', 'revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['course_id', 'id'], 'on_delete' => 'restrict'],
            ],
            'course_revisions' => [
                ['name' => 'fk_course_revisions_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_course_revisions_category_id', 'columns' => ['category_id'], 'referenced_table' => 'categories', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_course_revisions_created_by', 'columns' => ['created_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'enrollments' => [
                ['name' => 'fk_enrollments_user_id', 'columns' => ['user_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_enrollments_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'enrollment_grants' => [
                ['name' => 'fk_enrollment_grants_enrollment_id', 'columns' => ['enrollment_id'], 'referenced_table' => 'enrollments', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_enrollment_grants_payment_id', 'columns' => ['payment_id'], 'referenced_table' => 'payments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_enrollment_grants_granted_revision_id', 'columns' => ['granted_revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'lesson_progress' => [
                ['name' => 'fk_lesson_progress_enrollment_id', 'columns' => ['enrollment_id'], 'referenced_table' => 'enrollments', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_lesson_progress_lesson_id', 'columns' => ['lesson_id'], 'referenced_table' => 'lessons', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_lesson_progress_last_revision_id', 'columns' => ['last_revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_lesson_progress_completed_revision_id', 'columns' => ['completed_revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'reviews' => [
                ['name' => 'fk_reviews_enrollment_id', 'columns' => ['enrollment_id'], 'referenced_table' => 'enrollments', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'review_reports' => [
                ['name' => 'fk_review_reports_review_id', 'columns' => ['review_id'], 'referenced_table' => 'reviews', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_review_reports_user_id', 'columns' => ['user_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_review_reports_resolved_by', 'columns' => ['resolved_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'orders' => [
                ['name' => 'fk_orders_user_id', 'columns' => ['user_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_orders_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_orders_instructor_id', 'columns' => ['instructor_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_orders_settled_payment_id', 'columns' => ['settled_payment_id'], 'referenced_table' => 'payments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_orders_purchased_revision_id', 'columns' => ['purchased_revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'payments' => [
                ['name' => 'fk_payments_order_id', 'columns' => ['order_id'], 'referenced_table' => 'orders', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'payment_notifications' => [
                ['name' => 'fk_payment_notifications_payment_id', 'columns' => ['payment_id'], 'referenced_table' => 'payments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'revenue_policies' => [
                ['name' => 'fk_revenue_policies_approved_by', 'columns' => ['approved_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'revenue_allocations' => [
                ['name' => 'fk_revenue_allocations_payment_id', 'columns' => ['payment_id'], 'referenced_table' => 'payments', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_revenue_allocations_instructor_id', 'columns' => ['instructor_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_revenue_allocations_policy_id', 'columns' => ['policy_id'], 'referenced_table' => 'revenue_policies', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'financial_adjustments' => [
                ['name' => 'fk_financial_adjustments_allocation_id', 'columns' => ['allocation_id'], 'referenced_table' => 'revenue_allocations', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_financial_adjustments_reverses_id', 'columns' => ['reverses_id'], 'referenced_table' => 'financial_adjustments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_financial_adjustments_approved_by', 'columns' => ['approved_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'payouts' => [
                ['name' => 'fk_payouts_instructor_id', 'columns' => ['instructor_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_payouts_created_by', 'columns' => ['created_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_payouts_confirmed_by', 'columns' => ['confirmed_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
            'payout_items' => [
                ['name' => 'fk_payout_items_payout_id', 'columns' => ['payout_id'], 'referenced_table' => 'payouts', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
                ['name' => 'fk_payout_items_allocation_id', 'columns' => ['allocation_id'], 'referenced_table' => 'revenue_allocations', 'referenced_columns' => ['id'], 'on_delete' => 'restrict'],
            ],
            'audit_logs' => [
                ['name' => 'fk_audit_logs_actor_id', 'columns' => ['actor_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_course_id', 'columns' => ['course_id'], 'referenced_table' => 'courses', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_submission_id', 'columns' => ['submission_id'], 'referenced_table' => 'course_submissions', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_enrollment_id', 'columns' => ['enrollment_id'], 'referenced_table' => 'enrollments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_lesson_id', 'columns' => ['lesson_id'], 'referenced_table' => 'lessons', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_order_id', 'columns' => ['order_id'], 'referenced_table' => 'orders', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_payment_id', 'columns' => ['payment_id'], 'referenced_table' => 'payments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_payout_id', 'columns' => ['payout_id'], 'referenced_table' => 'payouts', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_notification_id', 'columns' => ['notification_id'], 'referenced_table' => 'payment_notifications', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_revision_id', 'columns' => ['revision_id'], 'referenced_table' => 'course_revisions', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_grant_id', 'columns' => ['grant_id'], 'referenced_table' => 'enrollment_grants', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_allocation_id', 'columns' => ['allocation_id'], 'referenced_table' => 'revenue_allocations', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
                ['name' => 'fk_audit_logs_adjustment_id', 'columns' => ['adjustment_id'], 'referenced_table' => 'financial_adjustments', 'referenced_columns' => ['id'], 'on_delete' => 'set null'],
            ],
        ];
    }
};
