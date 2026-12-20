<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Both values are read off the organization row the request already
     * loaded, so neither needs an index.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->json('allowed_ip_ranges')->nullable();
            $table->unsignedSmallInteger('idle_timeout_minutes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn(['allowed_ip_ranges', 'idle_timeout_minutes']);
        });
    }
};
