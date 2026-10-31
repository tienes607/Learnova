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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('instructor_id');
            $table->string('order_number');
            $table->string('checkout_key')->nullable();
            $table->string('course_title');
            $table->decimal('list_price', 18, 2);
            $table->decimal('discount_amount', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3);
            $table->string('status', 100);
            $table->dateTime('expires_at')->nullable();
            $table->unsignedBigInteger('settled_payment_id')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->unsignedBigInteger('purchased_revision_id')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->unique('order_number', 'uq_orders_order_number');
            $table->unique('settled_payment_id', 'uq_orders_settled_payment_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
