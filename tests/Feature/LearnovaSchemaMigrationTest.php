<?php

use Illuminate\Support\Facades\Schema;

test('all imported tables and foreign keys are created', function () {
    $tables = [
        'users',
        'password_reset_tokens',
        'sessions',
        'categories',
        'courses',
        'sections',
        'lessons',
        'lesson_assets',
        'course_submissions',
        'course_revisions',
        'enrollments',
        'enrollment_grants',
        'lesson_progress',
        'reviews',
        'review_reports',
        'orders',
        'payments',
        'payment_notifications',
        'revenue_policies',
        'revenue_allocations',
        'financial_adjustments',
        'payouts',
        'payout_items',
        'audit_logs',
    ];

    expect(collect($tables)->every(fn (string $table): bool => Schema::hasTable($table)))->toBeTrue();

    $foreignKeys = collect($tables)
        ->flatMap(fn (string $table): array => Schema::getForeignKeys($table));

    $columnCount = collect($tables)
        ->sum(fn (string $table): int => count(Schema::getColumns($table)));

    $publishedRevisionForeignKey = collect(Schema::getForeignKeys('courses'))
        ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['id', 'published_revision_id']);

    expect($foreignKeys)->toHaveCount(61)
        ->and($columnCount)->toBe(307)
        ->and(Schema::hasColumns('courses', ['published_revision_id', 'content_version']))->toBeTrue()
        ->and($publishedRevisionForeignKey)->not->toBeNull()
        ->and($publishedRevisionForeignKey['foreign_table'])->toBe('course_revisions')
        ->and($publishedRevisionForeignKey['foreign_columns'])->toBe(['course_id', 'id']);
});
