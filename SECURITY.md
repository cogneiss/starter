# Security

## Verifying webhook signatures

Every webhook request follows the [Standard Webhooks](https://www.standardwebhooks.com)
scheme and carries three headers: `webhook-id` (the delivery's id, prefixed
`msg_`, the same on every retry), `webhook-timestamp` (Unix seconds) and
`webhook-signature` (one or more space-separated `v1,<base64>` entries). Each
entry is the base64 HMAC-SHA256 of `{webhook-id}.{webhook-timestamp}.{raw body}`.
The key is the base64-decoded part of the endpoint's signing secret after the
`whsec_` prefix; a secret without that prefix is used as raw bytes. Verify the
signature before trusting a delivery: it proves the body was not altered, and
the timestamp bounds how long a captured request can be replayed.

```php
function verifyWebhook(string $id, int $timestamp, string $body, string $signatures, string $secret): bool
{
    if (abs(time() - $timestamp) > 300) {
        return false;
    }

    $key = str_starts_with($secret, 'whsec_') ? base64_decode(substr($secret, 6), true) : $secret;
    $expected = 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));

    foreach (explode(' ', $signatures) as $candidate) {
        if (hash_equals($expected, $candidate)) {
            return true;
        }
    }

    return false;
}
```

Compute the HMAC over the exact raw request body; re-encoding the JSON will
change the bytes and fail verification.

## Tenant isolation

Every API request resolves its organization from the token that authenticated
it — never from a header, a route parameter or a request body. Scoping happens
at the query level, so a record belonging to another organization is
indistinguishable from a record that does not exist: both answer 404, never 403. The same rule gates the admin area — without the `platform` ability the
URL itself answers 404.

## Outgoing webhook SSRF guard

Webhook endpoint URLs are validated when saved _and_ re-checked at delivery
time, after DNS resolution: the resolved address is refused if it is private,
loopback, link-local or otherwise non-routable. Re-checking after resolution
is what defeats DNS rebinding — a hostname that pointed somewhere public at
save time and somewhere internal at delivery time is refused, and the delivery
row records it as blocked.

## Content Security Policy

Every HTML response carries an enforcing CSP with per-request nonces — no
`unsafe-inline` script or style. A script injected into page content does not
execute; it fails the policy.

## GDPR

A user can export their personal data (queued, delivered as a download) and
delete their account. Deletion anonymises rather than shreds audit history,
and `php artisan gdpr:purge` hard-deletes anonymised accounts once the
retention window passes.

## Domain verification

An organization proves it controls a DNS name by publishing a TXT record
`starter-verify=<token>` at `_starter-verify.<name>`. A verified name is what
later features trust: email-domain join and custom hosts both treat it as proof
that the organization owns the name. An unverified claim grants nothing and
blocks nobody. Only one organization can hold a verified name, and a refused
claim never says who holds it. The token is published in DNS by design, so it is
not a secret, but it stays out of the audit log and application logs.

Verification is not permanent. `domains:recheck` runs daily, and a name whose
record is missing several checks in a row loses its verification; the people who
manage domains are notified. Anything that relied on the name stops trusting it
from that moment.

## Stripe webhooks

`POST /stripe/webhook` accepts events from Stripe only. The route answers 404
until `STRIPE_WEBHOOK_SECRET` and `STRIPE_SECRET` are set, because Cashier checks
a signature only when a secret is configured, so an unsigned endpoint is never
reachable. Every request must carry a valid `Stripe-Signature` within the
tolerance (`STRIPE_WEBHOOK_TOLERANCE`, 300 seconds); a bad or missing signature
is a 403. An event id is remembered for 24 hours, so a replayed event is
acknowledged and not processed twice. The CSRF exemption covers that single
path. Event payloads, keys and card data are never logged or audited.

## Custom domains

With `ORGANIZATIONS_RESOLVER=domain`, a request host can pick the organization,
so the host is treated as attacker input. Only a verified `host` claim resolves
(see Domain verification), and a user still needs a membership in the
organization behind the host, so a spoofed `Host` header gets nothing beyond what
that user could already see. Losing verification stops resolution within the next
request, because the cached answer is dropped, and at worst within 60 seconds if
the cache entry could not be forgotten. A custom host never serves sign-in: every
path redirects to the main host. The TLS check
(`/.well-known/starter-domain-check`) is rate limited and confirms only what DNS
and the TXT record already show. Set `TRUSTED_PROXIES` correctly, or the host the
application sees is the proxy's, not the visitor's.

## Reporting a vulnerability

Email the maintainers privately rather than opening a public issue. Do not
include working exploit payloads in the first message.
