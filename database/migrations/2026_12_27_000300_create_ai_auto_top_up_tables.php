<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `ai_auto_top_up_settings` is the choice, one row per organization.
     * `ai_auto_top_ups` is one row per attempt to buy a pack by itself and is
     * never deleted by the app; its id is the base of every Stripe idempotency
     * key. Neither table holds card data or an amount of money.
     */
    public function up(): void
    {
        Schema::create('ai_auto_top_up_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('pack');
            $table->bigInteger('threshold_micros');
            $table->unsignedSmallInteger('monthly_limit')->default(3);
            $table->foreignUuid('consented_by_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('consented_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->string('disabled_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_auto_top_ups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('pack');
            $table->bigInteger('credit_micros');
            $table->string('status');
            $table->string('stripe_invoice_id')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'stripe_invoice_id']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'created_at']);
        });

        RowSecurity::protectTable('ai_auto_top_up_settings');
        RowSecurity::protectTable('ai_auto_top_ups');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('ai_auto_top_ups');
        RowSecurity::unprotectTable('ai_auto_top_up_settings');

        Schema::dropIfExists('ai_auto_top_ups');
        Schema::dropIfExists('ai_auto_top_up_settings');
    }
};
