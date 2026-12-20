<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown by App\Ai\Middleware\EnforceQuota while the platform kill switch is
 * on. It is an outage, not a quota: rendered as a typed 503 so a client does
 * not retry it as a rate limit.
 */
final class AiPlatformDisabledException extends RuntimeException
{
    public function render(Request $request): JsonResponse
    {
        return new JsonResponse([
            'error' => 'ai_platform_disabled',
            'message' => $this->getMessage(),
        ], 503);
    }
}
