<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table) {
        $table->id();
        $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
        $table->string('title');
        $table->text('content')->nullable()->comment('Nội dung văn bản mô tả cho bài học');
        $table->string('media_url')->nullable()->comment('Đường dẫn File trên AWS S3');
        $table->enum('media_type', ['video', 'pdf', 'text'])->default('text');
        $table->integer('duration')->default(0)->comment('Thời lượng bài học tính bằng giây');
        $table->integer('order_index')->default(0)->comment('Dùng để sắp xếp thứ tự kéo-thả');
        $table->timestamps();
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};
