<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('course_id');
            $table->string('title', 255);
            $table->longText('content')->nullable();
            $table->string('media_type', 24);
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['section_id', 'order_index'], 'uq_lessons_1');
            $table->foreign(['section_id'], 'fk_lessons_1')->references(['id'])->on('sections')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_lessons_2')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['section_id', 'course_id'], 'fk_lessons_3')->references(['id', 'course_id'])->on('sections')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lessons ADD CONSTRAINT ck_lessons_1 CHECK (media_type IN (\'video\',\'text\'))');
    }

    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};
