<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('revenue_allocations', function (Blueprint $table): void {
            $table->dateTime('disputed_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('revenue_allocations')->whereNotNull('disputed_at')->exists()) {
            throw new RuntimeException('Còn khoản doanh thu đang tranh chấp.');
        }

        Schema::table('revenue_allocations', function (Blueprint $table): void {
            $table->dropColumn('disputed_at');
        });
    }
};
