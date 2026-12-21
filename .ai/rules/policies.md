---
paths:
  - 'app/Policies/**'
---

# Policies

## Two gates on every authorization check: policy and permission
Every policy method checks both an ownership/relationship condition and a named permission (`$user->can('members.invite')`). A convention test enforces it, so a policy that only checks one gate fails the suite.

Permission names are `<resource>.<verb>`, lowercase and dot-separated (an underscore may join words inside the last segment, as in `ai.proposals.view_any`), and every one is declared in `App\Support\PermissionCatalog`. An unregistered or misnamed permission fails the guard test rather than silently denying access; `php artisan app:sync-permissions` writes the catalog to the database.

Every feature flag goes in `App\Enums\KnownFeatures` before it is used anywhere.

## A role editor grants only permissions they hold
Building or editing a role (`App\Actions\CreateOrganizationRole`, `UpdateOrganizationRole`) refuses any permission the editor does not hold themselves, `roles.manage` included. Decide what a person may do with a `PermissionCatalog` permission, never with a role name; `tests/Unit/Conventions/NoRoleNameChecksTest.php` fails on `hasRole('...')` and `hasAnyRole([...])` in `app/`.

## Putting somebody into a role takes every permission of that role
`RolePolicy::grant` alone is not enough: an unprotected role needs only `members.invite`. `App\Support\OrganizationRoleRules::assertAssignable` also requires the actor to hold every permission the role carries. The member role change (`OrganizationMemberController::update`) and `CreateOrganizationInvitation` (so the form, the import and the AI action) both call it. The role named by `organizations.transfer_demotion_role` cannot be renamed or deleted.
