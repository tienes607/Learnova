<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique('uq_users_email');
            $table->string('password');
            $table->string('avatar', 1024)->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('bio')->nullable();
            $table->text('experience')->nullable();
            $table->string('role', 20)->default('student');
            $table->string('status', 20)->default('active');
            $table->boolean('payouts_blocked')->default(false);
            $table->rememberToken();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            $table->index(
                ['role', 'status', 'created_at'],
                'ix_users_role_status_created'
            );
        });

        DB::statement(<<<'SQL'
                ALTER TABLE users
                    ADD CONSTRAINT ck_users_role
                        CHECK (role IN ('student', 'instructor', 'admin')),
                    ADD CONSTRAINT ck_users_status
                        CHECK (status IN ('active', 'locked')),
                    ADD CONSTRAINT ck_users_payout_block
                        CHECK (payouts_blocked IN (0, 1))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
