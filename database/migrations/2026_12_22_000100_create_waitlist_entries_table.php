<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /**
         * The same check as on users.email: no ASCII capital in a stored
         * address. SQLite goes without.
         */
        $emailChecks = match (DB::connection()->getDriverName()) {
            'pgsql' => [
                "alter table waitlist_entries add constraint waitlist_entries_email_lowercase check (email !~ '[A-Z]')",
            ],
            'mysql' => [
                "alter table waitlist_entries add constraint waitlist_entries_email_lowercase check (not regexp_like(email, '[A-Z]', 'c'))",
            ],
            'sqlite' => [],
            default => throw new RuntimeException('No lower-case email check is written for this database driver.'),
        };

        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('status')->default('pending');
            $table->foreignUuid('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('decided_by_id');
        });

        foreach ($emailChecks as $emailCheck) {
            DB::statement($emailCheck);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
