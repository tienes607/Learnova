<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('course_id');
            $table->dateTime('enrolled_at', 6);
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'course_id'], 'uq_enrollments_1');
            $table->index(['course_id', 'enrolled_at'], 'ix_enrollments_2');
            $table->foreign(['user_id'], 'fk_enrollments_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_enrollments_2')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
