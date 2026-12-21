<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * spatie/laravel-medialibrary's media table, adapted: every model here has a
 * UUID key, so the morph is uuidMorphs, and each row belongs to an organization.
 * The package's bigint key and its globally unique uuid column are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();

            $table->uuidMorphs('model');
            $table->uuid()->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable()->index();

            $table->nullableTimestamps();

            $table->index(['organization_id', 'model_type', 'model_id']);
        });

        RowSecurity::protectTable('media');
    }

    public function down(): void
    {
        RowSecurity::unprotectTable('media');

        Schema::dropIfExists('media');
    }
};
