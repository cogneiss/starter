<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /**
         * One organization holds a verified (domain, purpose); unverified claims
         * never block anyone. Partial on PostgreSQL and SQLite; MySQL has no
         * partial index, so there the key part is an expression that is null
         * while the row is unverified. An engine with neither form stops here,
         * before the table exists without its rule.
         */
        $verifiedUnique = match (DB::connection()->getDriverName()) {
            'pgsql', 'sqlite' => 'create unique index organization_domains_verified_unique
             on organization_domains (domain, purpose)
             where verified_at is not null',
            'mysql' => 'create unique index organization_domains_verified_unique
             on organization_domains ((if(verified_at is null, null, domain)), purpose)',
            default => throw new RuntimeException('No verified-domain unique index is written for this database driver.'),
        };

        $lowercaseCheck = match (DB::connection()->getDriverName()) {
            'pgsql' => "alter table organization_domains add constraint organization_domains_domain_lowercase check (domain !~ '[A-Z]')",
            'mysql' => "alter table organization_domains add constraint organization_domains_domain_lowercase check (not regexp_like(domain, '[A-Z]', 'c'))",
            default => null,
        };

        Schema::create('organization_domains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 253);
            $table->string('purpose', 20);
            $table->string('verification_token', 64);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedSmallInteger('failed_checks')->default(0);
            $table->string('join_mode', 20)->nullable();
            $table->string('join_role', 125)->nullable();
            $table->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'domain', 'purpose']);
            $table->index(['verified_at', 'last_checked_at']);
            $table->index('created_by_id');
        });

        DB::statement($verifiedUnique);

        if ($lowercaseCheck !== null) {
            DB::statement($lowercaseCheck);
        }

        RowSecurity::protectTable('organization_domains');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('organization_domains');

        Schema::dropIfExists('organization_domains');
    }
};
