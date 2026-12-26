<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per day of platform revenue. Platform-owned: it names no
 * organization, so the totals survive an organization purge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenue_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('captured_on')->unique();
            $table->string('currency', 3);
            $table->bigInteger('mrr_micros');
            $table->bigInteger('new_mrr_micros')->default(0);
            $table->bigInteger('expansion_mrr_micros')->default(0);
            $table->bigInteger('contraction_mrr_micros')->default(0);
            $table->bigInteger('churned_mrr_micros')->default(0);
            $table->unsignedInteger('paying_subscriptions');
            $table->unsignedInteger('new_subscriptions')->default(0);
            $table->unsignedInteger('churned_subscriptions')->default(0);
            $table->unsignedInteger('trialing_subscriptions')->default(0);
            $table->unsignedInteger('unpriced_subscriptions')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_snapshots');
    }
};
