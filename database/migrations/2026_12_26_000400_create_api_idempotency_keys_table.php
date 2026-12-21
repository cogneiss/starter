<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per Idempotency-Key a token has sent. A table rather than a cache
     * lock: a replay has to survive cache eviction, and the unique index is the
     * race guard between two identical requests. A null response_status means
     * the first request is still running.
     */
    public function up(): void
    {
        Schema::create('api_idempotency_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('key', 255);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(['organization_id', 'token_id', 'key']);
            $table->index('token_id');
            $table->index('expires_at');
        });

        RowSecurity::protectTable('api_idempotency_keys');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('api_idempotency_keys');

        Schema::dropIfExists('api_idempotency_keys');
    }
};
