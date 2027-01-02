<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payments', 'payouts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dateTime('last_vnpay_check_at', 6)->nullable();
                $table->string('vnpay_check_issue')->nullable();
                if ($tableName === 'payments') {
                    $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->restrictOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['payouts', 'payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if ($tableName === 'payments') {
                    $table->dropConstrainedForeignId('assigned_admin_id');
                }
                $table->dropColumn(['last_vnpay_check_at', 'vnpay_check_issue']);
            });
        }
    }
};
