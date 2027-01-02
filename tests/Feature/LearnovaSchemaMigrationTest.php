<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the documented application tables and foreign keys are created', function (): void {
    $tables = [
        'users',
        'roles',
        'permissions',
        'role_permissions',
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
        'demo_wallets',
        'payout_items',
        'audit_logs',
        'cache',
        'cache_locks',
        'notifications',
    ];

    expect(collect($tables)->every(fn (string $table): bool => Schema::hasTable($table)))->toBeTrue();

    $foreignKeys = collect($tables)
        ->flatMap(fn (string $table): array => Schema::getForeignKeys($table));

    $columnCount = collect($tables)
        ->sum(fn (string $table): int => count(Schema::getColumns($table)));

    $publishedRevisionForeignKey = collect(Schema::getForeignKeys('courses'))
        ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['id', 'published_revision_id']);

    expect($foreignKeys)->toHaveCount(79)
        ->and($columnCount)->toBe(357)
        ->and(Schema::hasColumns('payments', ['last_vnpay_check_at', 'vnpay_check_issue']))->toBeTrue()
        ->and(Schema::hasColumns('payouts', ['last_vnpay_check_at', 'vnpay_check_issue']))->toBeTrue()
        ->and(collect(Schema::getForeignKeys('payments'))->firstWhere('columns', ['assigned_admin_id'])['foreign_table'])->toBe('users')
        ->and(collect(Schema::getForeignKeys('payouts'))->firstWhere('columns', ['assigned_admin_id'])['foreign_table'])->toBe('users')
        ->and(Schema::getColumnType('notifications', 'read_at'))->toBe('datetime')
        ->and(Schema::hasColumns('revenue_allocations', ['disputed_at', 'fee_before_split']))->toBeTrue()
        ->and(Schema::hasColumn('revenue_policies', 'gateway_fee_rate'))->toBeTrue()
        ->and(collect(Schema::getForeignKeys('payment_notifications'))->firstWhere('columns', ['payout_id'])['foreign_table'])->toBe('payouts')
        ->and(Schema::hasColumns('courses', ['published_revision_id', 'content_version']))->toBeTrue()
        ->and($publishedRevisionForeignKey)->not->toBeNull()
        ->and($publishedRevisionForeignKey['foreign_table'])->toBe('course_revisions')
        ->and($publishedRevisionForeignKey['foreign_columns'])->toBe(['course_id', 'id']);
});

test('upgrading extends existing order deadlines across midnight and preserves their recorded events', function (): void {
    DB::statement('CREATE TEMPORARY TABLE orders (
        id INT PRIMARY KEY, status VARCHAR(24), created_at DATETIME(6), expires_at DATETIME(6), expired_at DATETIME(6),
        CONSTRAINT ck_orders_8 CHECK (expires_at = DATE_ADD(created_at, INTERVAL 30 MINUTE))
    )');

    try {
        $createdAt = '2026-11-30 23:10:00.123456';
        $oldDeadline = '2026-11-30 23:40:00.123456';
        $newDeadline = '2026-12-01 00:10:00.123456';
        DB::table('orders')->insert([
            ['id' => 1, 'status' => 'pending', 'created_at' => $createdAt, 'expires_at' => $oldDeadline, 'expired_at' => null],
            ['id' => 2, 'status' => 'expired', 'created_at' => $createdAt, 'expires_at' => $oldDeadline, 'expired_at' => $oldDeadline],
        ]);
        $migration = require database_path('migrations/2026_12_01_050836_extend_order_payment_deadline_to_sixty_minutes.php');

        $migration->up();

        $this->assertDatabaseHas('orders', ['id' => 1, 'status' => 'pending', 'expires_at' => $newDeadline, 'expired_at' => null]);
        $this->assertDatabaseHas('orders', ['id' => 2, 'status' => 'expired', 'expires_at' => $newDeadline, 'expired_at' => $oldDeadline]);

        $migration->down();

        expect(DB::table('orders')->where('expires_at', $oldDeadline)->count())->toBe(2);
    } finally {
        DB::statement('DROP TEMPORARY TABLE orders');
    }
});
