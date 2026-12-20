<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The agent run that proposed the write, so the inbox can link a proposal to
     * the audit rows of that run. Null means a form block proposed it.
     */
    public function up(): void
    {
        Schema::table('ai_confirm_tokens', function (Blueprint $table): void {
            $table->string('run_id', 64)->nullable();
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_confirm_tokens', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'created_at']);
            $table->dropColumn('run_id');
        });
    }
};
