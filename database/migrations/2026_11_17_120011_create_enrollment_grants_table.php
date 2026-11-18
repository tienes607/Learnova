<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_grants', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('source', 24);
            $table->string('source_key', 100)->collation('utf8mb4_0900_bin');
            $table->dateTime('granted_at', 6);
            $table->unsignedBigInteger('granted_revision_id');
            $table->dateTime('revoked_at', 6)->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['enrollment_id'], 'uq_enrollment_grants_1');
            $table->unique(['payment_id'], 'uq_enrollment_grants_2');
            $table->unique(['source', 'source_key'], 'uq_enrollment_grants_3');
            $table->foreign(['enrollment_id'], 'fk_enrollment_grants_1')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['payment_id'], 'fk_enrollment_grants_2')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['granted_revision_id'], 'fk_enrollment_grants_3')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['revoked_by'], 'fk_enrollment_grants_4')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE enrollment_grants ADD CONSTRAINT ck_enrollment_grants_1 CHECK (source IN (\'paid\',\'free\')), ADD CONSTRAINT ck_enrollment_grants_2 CHECK ((source = \'paid\' AND payment_id IS NOT NULL) OR (source = \'free\' AND payment_id IS NULL)), ADD CONSTRAINT ck_enrollment_grants_3 CHECK ((revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL) OR (revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revocation_reason IS NOT NULL)), ADD CONSTRAINT ck_enrollment_grants_4 CHECK (revocation_reason IS NULL OR CHAR_LENGTH(TRIM(revocation_reason)) > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_grants');
    }
};
