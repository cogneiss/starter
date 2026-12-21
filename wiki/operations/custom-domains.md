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
updated: 2026-12-21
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

The application does not issue certificates. With a proxy that issues them on
demand (Caddy `on_demand_tls`, or the custom domain feature of Forge or Laravel
Cloud), point its `ask` URL at
`/.well-known/starter-domain-check?domain=<host>` on the main host
(`DomainCheckController`, route `well-known.domain-check`, 60 requests a minute).
It answers 200 for a verified custom host and 404 for everything else, so a
certificate is requested only for hosts an organization has proven it controls.
The answer reveals nothing DNS and the public TXT record do not already show.

## What is not tested

No test reaches DNS, a proxy or a certificate authority. Tests bind a fake TXT
lookup and call the application over its own routes. Wildcard and per-host
certificates, CNAME flattening at an apex and proxy configuration are the
operator's to check.
