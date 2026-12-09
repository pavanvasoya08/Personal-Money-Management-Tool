<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 60 of 64 — help_media — class E; Help screenshots (PNG, JPEG, WebP); detached, never deleted.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_media', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('help_article_id', 26)->nullable();
            $table->string('alt_text', 255);
            $table->string('storage_path', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->char('uploaded_by', 26);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index('uploaded_by', 'ix_help_media_uploaded_by');

            $table->foreign('help_article_id', 'fk_help_media_help_article')->references('id')->on('help_articles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_media');
    }
};
