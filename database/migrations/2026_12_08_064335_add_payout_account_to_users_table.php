<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('payout_contact_email')->nullable();
            $table->text('payout_account')->nullable();
            $table->text('pending_payout_account')->nullable();
        });

        DB::table('users')->whereNull('payout_contact_email')->update(['payout_contact_email' => DB::raw('email')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['payout_contact_email', 'payout_account', 'pending_payout_account']);
        });
    }
};
