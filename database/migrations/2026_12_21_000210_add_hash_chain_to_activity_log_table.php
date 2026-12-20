<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Both columns are nullable on purpose: rows written before chaining
     * existed keep a null hash, and audit:verify accepts nulls only before a
     * chain's first hashed row.
     */
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->string('previous_hash', 64)->nullable();
            $table->string('hash', 64)->nullable();
            $table->index(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'id']);
            $table->dropColumn(['previous_hash', 'hash']);
        });
    }
};
