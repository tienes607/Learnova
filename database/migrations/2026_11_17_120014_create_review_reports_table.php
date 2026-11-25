<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_reports', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('review_id');
            $table->unsignedBigInteger('user_id');
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->text('resolution')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['status', 'created_at'], 'ix_review_reports_1');
            $table->foreign(['review_id'], 'fk_review_reports_1')->references(['id'])->on('reviews')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['user_id'], 'fk_review_reports_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['resolved_by'], 'fk_review_reports_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE review_reports ADD CONSTRAINT ck_review_reports_1 CHECK (status IN (\'pending\',\'resolved\',\'dismissed\')), ADD CONSTRAINT ck_review_reports_2 CHECK (CHAR_LENGTH(TRIM(reason)) > 0), ADD CONSTRAINT ck_review_reports_3 CHECK ((status = \'pending\' AND resolved_by IS NULL AND resolved_at IS NULL AND resolution IS NULL) OR (status IN (\'resolved\',\'dismissed\') AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND resolution IS NOT NULL AND CHAR_LENGTH(TRIM(resolution)) > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reports');
    }
};
