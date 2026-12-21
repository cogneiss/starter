---
paths:
    - "app/Domains/**"
    - "app/Models/OrganizationDomain.php"
    - "config/domains.php"
---

# Domains

## TXT lookups go through `LooksUpTxtRecords`

Never call `dns_get_record` or any resolver directly. `App\Domains\LooksUpTxtRecords` is the one door, so tests bind `fakeTxtRecords()` and no test reaches the network.

## Never reveal which organization holds a domain

A name another organization holds verified fails with the same message and status as a missing record. Do not branch the response, the timing-visible work or the audit text on who holds it.
