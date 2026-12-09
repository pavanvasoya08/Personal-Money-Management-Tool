<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 23 of 64 — categories — income and expense categories, one level of subcategory. system_key marks
 * the five system categories posted to by the Calculation Rules.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('parent_id', 26)->nullable();
            $table->string('name', 100);
            $table->string('kind', 30);
            $table->string('icon', 50)->nullable();
            $table->string('color_token', 50)->nullable();
            $table->boolean('is_archived')->default(0);
            $table->smallInteger('sort_order')->default(0);
            $table->string('system_key', 40)->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_categories_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_categories_user_deleted');
            $table->index('deletion_batch_id', 'ix_categories_deletion_batch');
            $table->index('deleted_by', 'ix_categories_deleted_by');
            $table->index('created_by', 'ix_categories_created_by');
            $table->index('updated_by', 'ix_categories_updated_by');

            $table->foreign('user_id', 'fk_categories_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['parent_id', 'user_id'], 'fk_categories_parent')->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `categories` ADD CONSTRAINT `ck_categories_not_own_parent` CHECK (`parent_id` is null or `parent_id` <> `id`)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
