<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete()->restrictOnUpdate();
            $table->string('name');
            $table->string('slug')->unique('uq_categories_slug');
            $table->text('description')->nullable();
            $table->dateTime('created_at', 6)->change();
            $table->dateTime('updated_at', 6)->change();
        });

        DB::unprepared("CREATE TRIGGER categories_no_self_parent_insert AFTER INSERT ON categories FOR EACH ROW BEGIN IF NEW.parent_id = NEW.id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A category cannot be its own parent'; END IF; END");
        DB::unprepared("CREATE TRIGGER categories_no_self_parent_update BEFORE UPDATE ON categories FOR EACH ROW BEGIN IF NEW.parent_id = NEW.id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A category cannot be its own parent'; END IF; END");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS categories_no_self_parent_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS categories_no_self_parent_update');
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropUnique('uq_categories_slug');
            $table->dropColumn(['name', 'slug', 'description']);
            $table->timestamp('created_at')->nullable()->change();
            $table->timestamp('updated_at')->nullable()->change();
        });
    }
};
