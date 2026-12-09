<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 58 of 64 — help_articles — class E; draft / published / unpublished, never deleted (A1-11).
 * required_permission_key NULL = visible to every signed-in user.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_articles', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('help_category_id', 26);
            $table->string('title', 200);
            $table->string('slug', 200);
            $table->string('summary', 300)->nullable();
            $table->mediumText('body_html');
            $table->mediumText('body_text');
            $table->string('required_permission_key', 100)->nullable();
            $table->string('status', 30);
            $table->dateTime('published_at')->nullable();
            $table->dateTime('content_updated_at');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('slug', 'uq_help_articles_slug');
            $table->index(['status', 'help_category_id'], 'ix_help_articles_status_category');
            $table->fullText(['title', 'summary', 'body_text'], 'ft_help_articles_search');

            $table->foreign('help_category_id', 'fk_help_articles_help_category')->references('id')->on('help_categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_articles');
    }
};
