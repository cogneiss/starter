<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The MRR the last revenue snapshot counted for a subscription, 0 when it was
 * not paying. The next snapshot compares against it to split the movement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->bigInteger('snapshot_mrr_micros')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn('snapshot_mrr_micros');
        });
    }
};
