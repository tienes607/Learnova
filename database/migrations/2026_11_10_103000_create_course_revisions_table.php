<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->unsignedInteger('source_edit_version');
            $table->string('title');
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('level', 30)->nullable();
            $table->string('thumbnail', 1024)->nullable();
            $table->json('content_snapshot');
            $table->char('snapshot_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at', 6);
            $table->unique(['course_id', 'version_no'], 'uq_course_revisions_course_version');
            $table->unique(['course_id', 'id'], 'uq_course_revisions_course_id');
            $table->index(['category_id', 'level'], 'ix_course_revisions_category_level');
        });
        DB::statement("ALTER TABLE course_revisions ADD CONSTRAINT ck_course_revisions_version_no CHECK (version_no >= 1), ADD CONSTRAINT ck_course_revisions_source_edit_version CHECK (source_edit_version >= 1), ADD CONSTRAINT ck_course_revisions_level CHECK (level IS NULL OR level IN ('beginner', 'intermediate', 'advanced'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('course_revisions');
    }
};
