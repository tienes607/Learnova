<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->string('code', 20)->primary();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->string('code', 64)->primary();
        });
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->string('role', 20);
            $table->string('permission', 64);
            $table->primary(['role', 'permission']);
            $table->foreign('role')->references('code')->on('roles');
            $table->foreign('permission')->references('code')->on('permissions');
        });

        $grants = [
            'student' => ['orders.view-own', 'orders.pay-own'],
            'instructor' => ['panel.instructor', 'courses.teach', 'payouts.receive', 'payouts.view-own'],
            'admin' => [
                'panel.admin', 'users.manage', 'users.change-role', 'courses.manage', 'orders.manage',
                'reviews.manage', 'categories.manage', 'payouts.manage', 'revenue-policies.manage',
                'reports.view', 'reports.export', 'announcements.create',
            ],
        ];

        DB::transaction(function () use ($grants): void {
            foreach ($grants as $role => $permissions) {
                DB::table('roles')->insert(['code' => $role]);
                foreach ($permissions as $permission) {
                    DB::table('permissions')->insertOrIgnore(['code' => $permission]);
                    DB::table('role_permissions')->insert(['role' => $role, 'permission' => $permission]);
                }
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('role')->references('code')->on('roles');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['role']);
        });
        Schema::drop('role_permissions');
        Schema::drop('permissions');
        Schema::drop('roles');
    }
};
