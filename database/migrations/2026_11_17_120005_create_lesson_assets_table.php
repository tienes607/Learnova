<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_assets', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('lesson_id');
            $table->string('kind', 24);
            $table->string('storage_disk', 50);
            $table->string('object_key', 1024)->collation('utf8mb4_0900_bin');
            $table->string('object_version', 255)->collation('utf8mb4_0900_bin')->nullable();
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->collation('utf8mb4_0900_bin');
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['lesson_id', 'order_index'], 'uq_lesson_assets_1');
            $table->foreign(['lesson_id'], 'fk_lesson_assets_1')->references(['id'])->on('lessons')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lesson_assets ADD CONSTRAINT ck_lesson_assets_1 CHECK (kind IN (\'video\',\'document\'))');
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_assets');
    }
};
