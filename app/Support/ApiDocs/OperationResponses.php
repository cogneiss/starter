<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * The responses an `/api/v1` operation can answer, and the error body they share.
 */
final readonly class OperationResponses
{
    private const array ERRORS = [
        400 => 'The Idempotency-Key header is missing or longer than 255 characters.',
        401 => 'No token, or a token that is revoked or expired.',
        403 => 'The token lacks the ability, or the request is refused. `code` may be `plan_feature_unavailable`.',
        404 => "No such record in the token's organization.",
        409 => 'A request with this Idempotency-Key is still being processed.',
        422 => 'The input is refused. `errors` names the fields; `code` may be `seat_limit_reached`.',
        429 => 'Too many requests.',
        500 => 'Something went wrong. `reference` identifies the error report.',
    ];

    private const string REUSED_KEY = 'An Idempotency-Key reused with a different request is also a 422, with `message` and no `errors`.';

    public function __construct(private Reference $error) {}

    public static function errorSchema(): ObjectType
    {
        $fields = new ObjectType();
        $fields->additionalProperties(DataSchema::listOf(new StringType()));

        $error = DataSchema::objectOf([
            'message' => new StringType(),
            'reference' => new StringType()->nullable(true),
            'code' => new StringType(),
            'errors' => $fields,
        ]);
        $error->setRequired(['message']);

        return $error;
    }

    public function success(int $status, string $description, Schema|Reference|null $schema = null): Response
    {
        $response = Response::make($status)
            ->setDescription($description)
            ->addHeader('X-RateLimit-Limit', $this->header('Requests allowed per minute.'))
            ->addHeader('X-RateLimit-Remaining', $this->header('Requests left in this window.'))
            ->addHeader('X-RateLimit-Reset', $this->header('Unix time at which the window resets.'));

        return $schema === null ? $response : $response->setContent('application/json', $schema);
    }

    /**
     * The errors every operation can answer, plus the ones named.
     *
     * @param  list<int>  $also
     */
    public function errors(Operation $operation, array $also): Operation
    {
        $statuses = [401, 403, 429, 500, ...$also];
        sort($statuses);

        foreach ($statuses as $status) {
            $response = $this->error($status);

            if ($status === 422 && $operation->method !== 'get') {
                $response->setDescription(self::ERRORS[422].' '.self::REUSED_KEY);
            }

            $operation->addResponse($response);
        }

        return $operation;
    }

    public function error(int $status): Response
    {
        $response = Response::make($status)
            ->setDescription(self::ERRORS[$status])
            ->setContent('application/json', $this->error);

        if ($status === 429) {
            $response->addHeader('Retry-After', $this->header('Seconds to wait before trying again.'));
        }

        return $response;
    }

    private function header(string $description): Header
    {
        return new Header(description: $description, schema: DataSchema::schema(new IntegerType()));
    }
}
