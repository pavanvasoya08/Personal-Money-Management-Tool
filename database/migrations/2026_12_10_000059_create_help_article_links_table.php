<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 59 of 64 — help_article_links — class E; related guides.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_article_links', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('help_article_id', 26);
            $table->char('related_article_id', 26);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->primary(['help_article_id', 'related_article_id']);

            $table->index('related_article_id', 'ix_help_article_links_related');

            $table->foreign('help_article_id', 'fk_help_article_links_help_article')->references('id')->on('help_articles')->restrictOnDelete();
            $table->foreign('related_article_id', 'fk_help_article_links_related_article')->references('id')->on('help_articles')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `help_article_links` ADD CONSTRAINT `ck_help_article_links_not_self` CHECK (`help_article_id` <> `related_article_id`)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('help_article_links');
    }
};
