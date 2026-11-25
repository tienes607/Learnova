<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('instructor_id');
            $table->string('order_number', 50)->collation('utf8mb4_0900_bin');
            $table->string('checkout_key', 100)->collation('utf8mb4_0900_bin');
            $table->string('course_title', 255);
            $table->decimal('list_price', 19, 2);
            $table->decimal('discount_amount', 19, 2);
            $table->decimal('amount', 19, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('status', 24)->default('pending');
            $table->dateTime('expires_at', 6);
            $table->unsignedBigInteger('settled_payment_id')->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->dateTime('expired_at', 6)->nullable();
            $table->unsignedBigInteger('purchased_revision_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['order_number'], 'uq_orders_1');
            $table->unique(['user_id', 'checkout_key'], 'uq_orders_2');
            $table->unique(['settled_payment_id'], 'uq_orders_3');
            $table->index(['user_id', 'created_at'], 'ix_orders_4');
            $table->index(['course_id', 'created_at'], 'ix_orders_5');
            $table->index(['status', 'expires_at'], 'ix_orders_6');
            $table->foreign(['user_id'], 'fk_orders_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_orders_2')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['instructor_id'], 'fk_orders_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['purchased_revision_id'], 'fk_orders_4')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id', 'purchased_revision_id'], 'fk_orders_5')->references(['course_id', 'id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT ck_orders_1 CHECK (MOD(list_price, 1) = 0 AND list_price > 0), ADD CONSTRAINT ck_orders_2 CHECK (MOD(discount_amount, 1) = 0 AND discount_amount >= 0), ADD CONSTRAINT ck_orders_3 CHECK (MOD(amount, 1) = 0 AND amount > 0), ADD CONSTRAINT ck_orders_4 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_orders_5 CHECK (status IN (\'pending\',\'paid\',\'cancelled\',\'expired\')), ADD CONSTRAINT ck_orders_6 CHECK (amount = list_price - discount_amount AND discount_amount < list_price), ADD CONSTRAINT ck_orders_7 CHECK ((status = \'paid\' AND settled_payment_id IS NOT NULL AND paid_at IS NOT NULL) OR (status <> \'paid\' AND settled_payment_id IS NULL AND paid_at IS NULL)), ADD CONSTRAINT ck_orders_8 CHECK (expires_at = DATE_ADD(created_at, INTERVAL 30 MINUTE)), ADD CONSTRAINT ck_orders_9 CHECK ((status <> \'cancelled\' OR cancelled_at IS NOT NULL) AND (status <> \'expired\' OR expired_at IS NOT NULL)), ADD CONSTRAINT ck_orders_10 CHECK (user_id <> instructor_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
