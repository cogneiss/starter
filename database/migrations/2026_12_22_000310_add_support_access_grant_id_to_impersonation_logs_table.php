<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('impersonation_logs', function (Blueprint $table): void {
            $table->foreignUuid('support_access_grant_id')
                ->nullable()
                ->constrained('support_access_grants')
                ->nullOnDelete();
            $table->index('support_access_grant_id');
        });
    }

    public function down(): void
    {
        Schema::table('impersonation_logs', function (Blueprint $table): void {
            $table->dropForeign(['support_access_grant_id']);
            $table->dropIndex(['support_access_grant_id']);
            $table->dropColumn('support_access_grant_id');
        });
    }
};
