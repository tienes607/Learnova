<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_submissions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('submitted_by');
            $table->string('status', 24)->default('pending');
            $table->dateTime('submitted_at', 6);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->text('reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['revision_id'], 'uq_course_submissions_1');
            $table->index(['status', 'submitted_at'], 'ix_course_submissions_2');
            $table->foreign(['course_id'], 'fk_course_submissions_1')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['revision_id'], 'fk_course_submissions_2')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['submitted_by'], 'fk_course_submissions_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['reviewed_by'], 'fk_course_submissions_4')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id', 'revision_id'], 'fk_course_submissions_5')->references(['course_id', 'id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE course_submissions ADD CONSTRAINT ck_course_submissions_1 CHECK (status IN (\'pending\',\'approved\',\'rejected\')), ADD CONSTRAINT ck_course_submissions_2 CHECK ((status = \'pending\' AND reviewed_by IS NULL AND reviewed_at IS NULL AND reason IS NULL) OR (status IN (\'approved\',\'rejected\') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)), ADD CONSTRAINT ck_course_submissions_3 CHECK (status <> \'rejected\' OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason)) > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('course_submissions');
    }
};
