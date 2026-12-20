<?php

declare(strict_types=1);

namespace App\Webhooks;

/**
 * Standard Webhooks signing: `v1,<base64(HMAC-SHA256(key, "{id}.{timestamp}.{body}"))>`.
 * The id and timestamp are part of the signed material and verification
 * refuses timestamps outside the tolerance window, so a captured request
 * cannot be replayed later even though its signature is genuine.
 *
 * The key is the base64-decoded bytes after `whsec_`. A secret without that
 * prefix (or whose remainder is not base64) is used as raw bytes.
 */
final class Signature
{
    public static function sign(string $id, int $timestamp, string $body, string $secret): string
    {
        return 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, self::key($secret), true));
    }

    /**
     * @param  string  $signatures  The `webhook-signature` header: space-separated `v1,<base64>` entries.
     */
    public static function verify(string $id, int $timestamp, string $body, string $signatures, string $secret, ?int $tolerance = null): bool
    {
        $tolerance ??= config()->integer('webhooks.tolerance');

        if (abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = self::sign($id, $timestamp, $body, $secret);
        $matched = false;

        foreach (explode(' ', $signatures) as $candidate) {
            if (hash_equals($expected, $candidate)) {
                $matched = true;
            }
        }

        return $matched;
    }

    private static function key(string $secret): string
    {
        if (str_starts_with($secret, 'whsec_')) {
            $decoded = base64_decode(mb_substr($secret, 6), true);

            if ($decoded !== false && $decoded !== '') {
                return $decoded;
            }
        }

        return $secret;
    }
}
