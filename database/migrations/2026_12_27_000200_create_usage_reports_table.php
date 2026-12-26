<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per frozen window of metered usage, and the id doubles as the
     * identifier Stripe dedupes the event on. `attempted_at` null means never
     * sent, `reported_at` null means Stripe has not confirmed it, and
     * `abandoned_at` is set when the row is too old to resend safely. The
     * unique index is also the index that leads with `organization_id`.
     */
    public function up(): void
    {
        Schema::create('usage_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('meter');
            $table->timestamp('window_start');
            $table->timestamp('window_end');
            $table->unsignedBigInteger('quantity');
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('abandoned_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'meter', 'window_start']);
        });

        RowSecurity::protectTable('usage_reports');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('usage_reports');

        Schema::dropIfExists('usage_reports');
    }
};
