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
        Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
        $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
        $table->string('title');
        $table->string('slug')->unique();
        $table->text('description')->nullable()->comment('Mô tả chi tiết, mục tiêu, yêu cầu đầu vào');
        $table->decimal('price', 10, 2)->default(0.00);
        $table->string('thumbnail')->nullable()->comment('Đường dẫn ảnh thumbnail lưu trên AWS S3');
        $table->enum('status', ['draft', 'pending', 'approved', 'published', 'unpublished', 'rejected'])->default('draft')->comment('Vòng đời khóa học');
        $table->text('reject_reason')->nullable()->comment('Lý do từ chối khi quản trị viên không duyệt khóa học');
        $table->timestamps();
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
