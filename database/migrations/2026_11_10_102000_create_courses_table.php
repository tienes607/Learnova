<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('slug')->unique('uq_courses_slug');
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->text('objectives')->nullable();
            $table->text('prerequisites')->nullable();
            $table->string('level', 30)->nullable();
            $table->decimal('price', 19, 2)->default(0);
            $table->decimal('sale_price', 19, 2)->nullable();
            $table->char('currency', 3)->default('VND');
            $table->string('thumbnail', 1024)->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('content_version')->default(1);
            $table->dateTime('published_at', 6)->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->dateTime('blocked_at', 6)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('block_reason')->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['instructor_id', 'status'], 'ix_courses_instructor_status');
            $table->index(['category_id', 'status', 'price'], 'ix_courses_category_status_price');
            $table->index(['status', 'published_at'], 'ix_courses_status_published');
            $table->index(['id', 'published_revision_id'], 'ix_courses_id_published_rev');
        });
        DB::statement("ALTER TABLE courses ADD CONSTRAINT ck_courses_status CHECK (status IN ('draft', 'published', 'unpublished')), ADD CONSTRAINT ck_courses_level CHECK (level IS NULL OR level IN ('beginner', 'intermediate', 'advanced')), ADD CONSTRAINT ck_courses_price CHECK (price >= 0 AND MOD(price, 1) = 0), ADD CONSTRAINT ck_courses_sale_price CHECK (sale_price IS NULL OR (sale_price > 0 AND sale_price < price AND MOD(sale_price, 1) = 0)), ADD CONSTRAINT ck_courses_content_version CHECK (content_version >= 1), ADD CONSTRAINT ck_courses_published_pointer CHECK (status <> 'published' OR published_revision_id IS NOT NULL), ADD CONSTRAINT ck_courses_block_group CHECK ((blocked_at IS NULL AND blocked_by IS NULL AND block_reason IS NULL) OR (blocked_at IS NOT NULL AND blocked_by IS NOT NULL AND block_reason IS NOT NULL AND CHAR_LENGTH(TRIM(block_reason)) > 0))");
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
