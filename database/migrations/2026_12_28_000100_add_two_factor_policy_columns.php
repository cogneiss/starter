<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-factor by role with a grace period. The clock lives on the membership
 * because the requirement is per organization: one organization's clock must
 * never decide for another. Each column is read off a row found by key, so none
 * needs an index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('requires_two_factor')->default(false);
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('two_factor_grace_days')->default(0);
        });

        Schema::table('organization_memberships', function (Blueprint $table): void {
            $table->timestamp('two_factor_grace_ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organization_memberships', function (Blueprint $table): void {
            $table->dropColumn('two_factor_grace_ends_at');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('two_factor_grace_days');
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('requires_two_factor');
        });
    }
};
