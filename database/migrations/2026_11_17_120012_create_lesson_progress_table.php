<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_progress', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('lesson_id');
            $table->boolean('is_completed')->default(0);
            $table->dateTime('completed_at', 6)->nullable();
            $table->string('completion_method', 24)->nullable();
            $table->dateTime('last_accessed_at', 6)->nullable();
            $table->unsignedInteger('last_position_seconds')->default(0);
            $table->unsignedBigInteger('last_revision_id')->nullable();
            $table->unsignedBigInteger('completed_revision_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['enrollment_id', 'lesson_id'], 'uq_lesson_progress_1');
            $table->index(['enrollment_id', 'last_accessed_at'], 'ix_lesson_progress_2');
            $table->foreign(['enrollment_id'], 'fk_lesson_progress_1')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['lesson_id'], 'fk_lesson_progress_2')->references(['id'])->on('lessons')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['last_revision_id'], 'fk_lesson_progress_3')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['completed_revision_id'], 'fk_lesson_progress_4')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lesson_progress ADD CONSTRAINT ck_lesson_progress_1 CHECK ((is_completed = 0 AND completed_at IS NULL AND completion_method IS NULL AND completed_revision_id IS NULL) OR (is_completed = 1 AND completed_at IS NOT NULL AND completion_method IS NOT NULL AND completion_method = \'manual\' AND completed_revision_id IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_progress');
    }
};
