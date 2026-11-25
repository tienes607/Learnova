<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->string('id', 255)->collation('utf8mb4_0900_bin')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->unsignedInteger('last_activity');
            $table->index(['last_activity'], 'ix_sessions_1');
            $table->foreign(['user_id'], 'fk_sessions_1')->references(['id'])->on('users')->onDelete('cascade')->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
