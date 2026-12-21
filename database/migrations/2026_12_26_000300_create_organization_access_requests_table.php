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
         * One pending request per person and organization. Partial on PostgreSQL
         * and SQLite; MySQL has no partial index, so there the key part is an
         * expression that is null once the request is decided. An engine with
         * neither form stops here, before the table exists without its rule.
         */
        $pendingUnique = match (DB::connection()->getDriverName()) {
            'pgsql', 'sqlite' => "create unique index organization_access_requests_pending_unique
             on organization_access_requests (organization_id, user_id)
             where status = 'pending'",
            'mysql' => "create unique index organization_access_requests_pending_unique
             on organization_access_requests (organization_id, (if(status = 'pending', user_id, null)))",
            default => throw new RuntimeException('No pending-request unique index is written for this database driver.'),
        };

        Schema::create('organization_access_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('organization_domain_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'created_at'], 'organization_access_requests_status_index');
            $table->index('user_id');
            $table->index('organization_domain_id');
            $table->index('decided_by_id');
        });

        DB::statement($pendingUnique);

        RowSecurity::protectTable('organization_access_requests');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('organization_access_requests');

        Schema::dropIfExists('organization_access_requests');
    }
};
