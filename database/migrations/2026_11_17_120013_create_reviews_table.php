<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 24)->default('published');
            $table->dateTime('deleted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['enrollment_id'], 'uq_reviews_1');
            $table->index(['status', 'created_at'], 'ix_reviews_2');
            $table->foreign(['enrollment_id'], 'fk_reviews_1')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT ck_reviews_1 CHECK (status IN (\'published\',\'hidden\',\'deleted\')), ADD CONSTRAINT ck_reviews_2 CHECK (rating BETWEEN 1 AND 5), ADD CONSTRAINT ck_reviews_3 CHECK ((status = \'deleted\' AND deleted_at IS NOT NULL) OR (status <> \'deleted\' AND deleted_at IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
