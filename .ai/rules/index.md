# Project Rules Index

Before planning or editing, check every row for a glob matching the file's path and read every matching rule file. A file may match multiple rows.

| Applies to | Rule file |
| --- | --- |
| app/Ai/**, app/Mcp/**, config/ai.php, tests/Evals/** | .ai/rules/ai.md |
| app/**, config/email_blocking.php, config/phone.php | .ai/rules/app.md |
| app/Billing/**, app/Http/Controllers/StripeWebhookController.php, app/Http/Middleware/EnsureStripeWebhookConfigured.php, app/Listeners/RecordBillingEvent.php, app/Http/Middleware/EnsureOrganizationInGoodStanding.php, app/Actions/ResolveBillingStanding.php, app/Jobs/SyncOrganizationSubscription.php, config/cashier.php, config/billing.php, app/Models/Subscription*.php, app/Http/Controllers/OrganizationBilling*Controller.php, app/Http/Controllers/Concerns/ResolvesBillableOrganization.php, app/Actions/StartBillingCheckout.php, app/Actions/OpenBillingPortal.php, app/Actions/StartCreditPackCheckout.php, app/Actions/GrantPlanCredits.php, app/Billing/CreditPack*.php, app/Http/Requests/StartCreditPackCheckoutRequest.php, app/Actions/GrantTrialCredits.php, app/Notifications/TrialEndingNotification.php, app/Notifications/PaymentFailedNotification.php | .ai/rules/billing.md |
| app/Actions/AssessApiTokenRisk.php, app/Admin/**, app/Http/Controllers/Api/**, app/Http/Middleware/**, app/Listeners/RecordApiTokenUse.php, app/Support/Analytics/**, app/Support/Health/**, app/Support/Reporting/**, app/Webhooks/**, config/api.php, config/audit.php, config/webhooks.php, routes/api.php | .ai/rules/boost/actions-admin-analytics-api-health-listeners-middleware-reporting-webhooks-config-routes.md |
| app/Actions/ApplyBulkAction.php, app/Http/Controllers/Concerns/**, app/Imports/**, app/Onboarding/**, app/Support/ResourceQuery.php, app/Support/Spreadsheets/**, config/uploads.php, resources/js/components/data-table*.tsx, resources/js/hooks/**, resources/js/lib/** | .ai/rules/boost/actions-concerns-imports-onboarding-spreadsheets-support-components-config-hooks-lib.md |
| app/Actions/** | .ai/rules/boost/actions.md |
| app/Ai/**, app/Mcp/**, config/ai.php, tests/Evals/** | .ai/rules/boost/ai-evals-mcp-config.md |
| app/Http/**, routes/** | .ai/rules/boost/http-routes.md |
| database/migrations/** | .ai/rules/boost/migrations.md |
| app/Models/**, database/migrations/** | .ai/rules/boost/models-migrations.md |
| app/Models/** | .ai/rules/boost/models.md |
| tests/** | .ai/rules/boost/tests.md |
| bootstrap/** | .ai/rules/bootstrap.md |
| config/cache.php, config/database.php, config/queue.php, config/session.php, routes/console.php | .ai/rules/cache.md |
| .github/**, composer.json, package.json | .ai/rules/ci.md |
| database/migrations/**, config/database.php | .ai/rules/database.md |
| wiki/**, .ai/**, *.md | .ai/rules/docs.md |
| app/Domains/**, app/Models/OrganizationDomain.php, config/domains.php | .ai/rules/domains.md |
| **, {AGENTS,CLAUDE}.md | .ai/rules/general.md |
| routes/api.php, app/Http/Controllers/Api/**, app/Http/Middleware/EnsureTokenMatchesOrganization.php, app/Http/Middleware/EnforceTokenNetworkPolicy.php, app/Http/Middleware/ThrottleFailedApiAuthentication.php, app/Actions/AssessApiTokenRisk.php, app/Listeners/RecordApiTokenUse.php, app/Http/Middleware/ApplyRateTier.php, app/Http/Middleware/LogApiRequest.php, app/Http/Middleware/EnsurePlatformAdmin.php, app/Http/Middleware/SetContentSecurityPolicy.php, app/Http/Middleware/ProtectPublicForm.php, app/Webhooks/**, app/Admin/**, app/Support/Analytics/**, app/Support/Reporting/**, app/Support/Health/**, config/api.php, config/webhooks.php, config/audit.php | .ai/rules/platform-ops.md |
| app/Policies/** | .ai/rules/policies.md |
| app/Models/**, app/Data/**, app/Resources/**, app/Http/Controllers/** | .ai/rules/resources.md |
| app/Support/ResourceQuery.php, app/Http/Controllers/Concerns/**, app/Onboarding/**, app/Imports/**, resources/js/components/data-table*.tsx, resources/js/lib/**, resources/js/hooks/**, app/Support/Spreadsheets/**, config/uploads.php | .ai/rules/ux.md |
