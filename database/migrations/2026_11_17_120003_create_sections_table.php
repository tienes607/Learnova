<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['course_id', 'order_index'], 'uq_sections_1');
            $table->unique(['id', 'course_id'], 'uq_sections_2');
            $table->foreign(['course_id'], 'fk_sections_1')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
