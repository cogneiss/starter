<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Media;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
final class MediaFactory extends Factory
{
    protected $model = Media::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'model_type' => (new Organization)->getMorphClass(),
            'model_id' => fn (array $attributes): mixed => $attributes['organization_id'],
            'uuid' => fake()->uuid(),
            'collection_name' => 'default',
            'name' => 'file',
            'file_name' => 'file.png',
            'mime_type' => 'image/png',
            'disk' => 'local',
            'size' => 1024,
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => [],
            'responsive_images' => [],
        ];
    }
}
