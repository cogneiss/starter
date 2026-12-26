---
title: Custom domains
status: current
supersedes: []
code_refs:
    - app/Auth/Resolvers/DomainOrganizationResolver.php
    - app/Http/Middleware/RedirectCustomDomainToApex.php
    - app/Http/Controllers/DomainCheckController.php
    - app/Support/HostClassifier.php
    - routes/web.php
    - config/organizations.php
    - config/session.php
updated: 2026-12-26
---

# Custom domains

An organization can be reached on its own hostname. Set `ORGANIZATIONS_RESOLVER=domain`
(`config/organizations.php`). The application does the resolving; DNS and the
certificate are the host's job and are not tested here.

## Steps for an organization

1. In Settings, Domains, add the hostname with the purpose "Host name".
2. Publish the TXT record shown there and press Verify
   ([[domains/organization-domains]]).
3. Publish a CNAME record from the hostname to the target the page shows, which
   is the host of `app.url`.

Until step 2 succeeds the host resolves to nothing. If the TXT record later
disappears, `domains:recheck` drops the verification and the host stops resolving.

## What the application does with the host

`DomainOrganizationResolver` resolves a verified host for a member
([[domains/organization-resolvers]]). The custom host is a branded entry point:
`RedirectCustomDomainToApex` redirects every path on it to the same path on the main host, so sign-in, registration, passkeys,
password reset and the app itself all run on the main host. No session lives on
the custom host, which is why `SESSION_DOMAIN` stays unset
([[operations/hosting]]). Returning to the custom host after sign-in is not
implemented.

Known limit: the redirect always lands on the main host, not on the organization's
subdomain, and carries no intended URL back. A POST arrives as a GET (302). For
the same reason the membership check in `DomainOrganizationResolver` is reached
only by code that calls it directly, not by a web request. The upgrade path is to
resolve the host's organization in the middleware and redirect to its subdomain
with an intended URL limited to verified hosts.

## Certificates

The application does not issue certificates. What ships is the ask endpoint,
`/.well-known/starter-domain-check?domain=<host>` on the main host
(`app/Http/Controllers/DomainCheckController.php`, route `well-known.domain-check`
in `routes/web.php`). It answers 200 for a verified custom host and 404 for
everything else, so a certificate is requested only for hosts an organization has
proven it controls. The answer reveals nothing DNS and the public TXT record do
not already show. The route is throttled to 60 requests a minute. A proxy asks
from one address, so that limit covers all its asks together.

The steps below are not run here.

### Caddy

1. Put Caddy in front of the application and point each organization's CNAME at it.
2. Turn on on-demand TLS with the ask URL. Caddy appends `?domain=<host>`.

```text
{
    on_demand_tls {
        ask https://app.example.com/.well-known/starter-domain-check
    }
}

https:// {
    tls {
        on_demand
    }
    reverse_proxy 127.0.0.1:8000
}
```

3. Replace `app.example.com` with the host of `app.url`, and the upstream with
   your application. The main host needs its own certificate, or the ask URL
   itself cannot be reached over HTTPS.
4. Set `TRUSTED_PROXIES` so the application sees the client's address
   ([[operations/hosting]]).

### Laravel Forge

A Forge server is yours, so you can run Caddy or another proxy with on-demand
certificates in front of the site. Whether Forge itself can call an ask URL is not
documented here.

### Laravel Cloud

Not documented here: whether Cloud's custom domain feature can call an ask URL,
or whether it needs each domain registered with Cloud first. Check before you
promise organizations their own hostname there.

### What to test

- The ask URL answers 200 for a verified host and 404 for an unverified one.
- A first HTTPS request to a verified host gets a certificate.
- A host that was never verified gets none.
- A host whose TXT record was removed answers 404 after `domains:recheck`.

## What is not tested

No test reaches DNS, a proxy or a certificate authority. Tests bind a fake TXT
lookup and call the application over its own routes. Wildcard and per-host
certificates, CNAME flattening at an apex and proxy configuration are the
operator's to check.
