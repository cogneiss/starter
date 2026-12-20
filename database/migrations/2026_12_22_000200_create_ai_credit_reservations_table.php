<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A run holds an estimate of its cost here until the real charge lands on
     * the ledger. The ledger stays append-only and records real charges only.
     */
    public function up(): void
    {
        Schema::create('ai_credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('run_id', 64);
            $table->bigInteger('amount_micros');
            $table->string('status')->default('held');
            $table->timestamp('expires_at');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'run_id']);
            $table->index(['organization_id', 'status']);
            $table->index(['status', 'expires_at']);
            $table->index('user_id');
        });

        // SQLite cannot add a check constraint to an existing table, and the amount is validated in ReserveAiCredits.
        if (in_array(DB::connection()->getDriverName(), ['pgsql', 'mysql'], true)) {
            DB::statement('alter table ai_credit_reservations add constraint ai_credit_reservations_amount_positive check (amount_micros > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_credit_reservations');
    }
};
