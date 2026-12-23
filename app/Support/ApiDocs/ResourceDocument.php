<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use App\Resources\ResourceRegistry;
use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\HttpSecurityScheme;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\RuleTransforming\RuleSetToSchemaTransformer;
use Spatie\LaravelData\Support\DataConfig;

/**
 * Writes `/api/v1` into the OpenAPI document from the resource registry. The
 * routes are generic (`{resource}`), so they are excluded from Scramble's
 * inference and every registered resource is described here instead.
 */
final readonly class ResourceDocument implements DocumentTransformer
{
    public function __construct(private TypeTransformer $typeTransformer) {}

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $data = new DataSchema($document->components, resolve(DataConfig::class));
        $rules = new RuleSchema(new RuleSetToSchemaTransformer($this->typeTransformer, $context->config->ruleTransformers));
        $error = $document->components->addSchema('Error', DataSchema::schema(OperationResponses::errorSchema()));

        $document->secure(new HttpSecurityScheme('bearer')->as('bearer'));

        $operations = new ResourceOperations($data, $rules, new OperationResponses($error), new OperationParameters());

        $root = new Path('');
        $root->addOperation($operations->catalogue());

        $document->addPath($root);

        foreach (resolve(ResourceRegistry::class)->all() as $resource) {
            foreach ($operations->paths($resource) as $path) {
                $document->addPath($path);
            }
        }
    }
}
