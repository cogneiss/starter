<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cashier's subscriptions table, adapted: the owner column is organization_id
 * and the package's bigint key is kept (database.md allows a package key).
 * The stripe_id unique index is global on purpose: Stripe's ids are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('stripe_id')->unique();
            $table->string('stripe_status');
            $table->string('stripe_price')->nullable();
            $table->integer('quantity')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'stripe_status']);
        });

        RowSecurity::protectTable('subscriptions');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('subscriptions');

        Schema::dropIfExists('subscriptions');
    }
};
