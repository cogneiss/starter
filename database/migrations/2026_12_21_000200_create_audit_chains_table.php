<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per audit hash chain: one per organization plus one for the
     * platform (organization_id null). The row is the lock writers take and
     * the place the chain's head and prune anchor live.
     */
    public function up(): void
    {
        Schema::create('audit_chains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('chain_key', 64)->unique();
            $table->foreignUuid('organization_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->string('head_hash', 64);
            $table->unsignedBigInteger('head_activity_id')->nullable();
            $table->string('anchor_hash', 64)->default(str_repeat('0', 64));
            $table->unsignedBigInteger('anchor_activity_id')->nullable();
            $table->timestamp('anchored_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_chains');
    }
};
