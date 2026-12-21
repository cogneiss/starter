---
paths:
  - 'bootstrap/**'
---

# Bootstrap

## ResolveOrganization must run before route model binding
`ResolveOrganization` is prepended to the middleware priority list in `bootstrap/app.php`. Route model binding queries organization-scoped models, so if the organization is not bound before substitution runs, every bound model lookup throws `OrganizationContextMissing`. Adding middleware to the `web` group is fine; reordering or removing that priority entry is not.

## The standing gate runs after ResolveOrganization
`EnsureOrganizationInGoodStanding` reads the resolved organization's subscription, so it sits right after `ResolveOrganization` in the web group; it is never placed before it.

## Host checks go through HostClassifier
To ask whether a host is the apex, an organization subdomain or a custom domain, call `App\Support\HostClassifier::classify()`; never string-match on `app.url`.
