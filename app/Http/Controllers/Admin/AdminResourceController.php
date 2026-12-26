<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Admin\AdminResource;
use App\Admin\AdminResources;
use App\Data\AdminRowData;
use App\Enums\ExportFormat;
use App\Http\Controllers\Concerns\ListsResources;
use App\Models\Activity;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Resources\ResourceColumn;
use App\Support\ResourceQuery;
use App\Support\RowSecurity;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every admin page, one controller. The page set is `AdminResources::pages()`
 * — a key outside it is a 404 — and every view and every export writes an
 * audit entry naming the admin and the tenant it looked at, because a control
 * plane that reads across organizations without leaving a trace is a liability
 * rather than a feature.
 */
final readonly class AdminResourceController
{
    use ListsResources;

    public function index(Request $request, #[CurrentUser] User $user, string $page): Response|StreamedResponse
    {
        $resource = AdminResources::pages()[$page] ?? null;

        abort_if($resource === null, 404);

        // Every admin page reads across organizations (AdminResources builds
        // unscoped queries), so the policy is bypassed for the whole request.
        if ($this->exportFormat($request) instanceof ExportFormat) {
            return RowSecurity::bypass(fn (): StreamedResponse => $this->export($resource, $user, $request));
        }

        return RowSecurity::bypass(fn (): Response => $this->show($resource, $user, $request));
    }

    private function export(AdminResource $resource, User $user, Request $request): StreamedResponse
    {
        $this->audit($user, $resource, $request, 'exported');

        $response = $this->exportResource($resource, $request);
        $stream = $response->getCallback();

        // The stream runs after index() returns, so it carries its own bypass.
        if ($stream instanceof Closure) {
            $response->setCallback(function () use ($stream): void {
                RowSecurity::bypass(function () use ($stream): bool {
                    $stream();

                    return true;
                });
            });
        }

        return $response;
    }

    private function show(AdminResource $resource, User $user, Request $request): Response
    {
        $this->audit($user, $resource, $request, 'viewed');

        $columns = $resource->columns();

        return Inertia::render('admin/index', [
            'page' => $resource->key(),
            'label' => $resource->label(),
            'pages' => $this->navigation(),
            'columns' => $this->columnHeaders($resource, $columns),
            'list' => $this->listResource(
                $resource,
                $request,
                fn (Model $record): AdminRowData => AdminRowData::fromModel($record, $columns),
            ),
            'recentFailures' => $resource->key() === 'webhook-endpoints' ? $this->recentFailures() : null,
        ]);
    }

    /**
     * The audit entry a cross-organization read leaves behind. When the page is
     * narrowed to exactly one organization the entry belongs to that tenant's
     * ledger; an aggregate view is filed at the platform level instead.
     */
    private function audit(User $user, AdminResource $resource, Request $request, string $event): void
    {
        $tenant = $this->tenantIn($resource, $request);

        Activity::query()->create([
            'organization_id' => $tenant,
            'log_name' => 'admin',
            'description' => sprintf('%s admin %s for %s', $event, $resource->key(), $tenant ?? 'platform'),
            'event' => $event,
            'causer_type' => $user->getMorphClass(),
            'causer_id' => $user->id,
        ]);
    }

    private function tenantIn(AdminResource $resource, Request $request): ?string
    {
        $chosen = ResourceQuery::fromRequest($request, $resource)->filters['organization'] ?? null;

        if (is_array($chosen) && count($chosen) === 1 && is_string($chosen[0] ?? null)) {
            return $chosen[0];
        }

        return null;
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function navigation(): array
    {
        $pages = [];

        foreach (AdminResources::pages() as $page) {
            $pages[] = ['key' => $page->key(), 'label' => $page->label()];
        }

        return $pages;
    }

    /**
     * @param  list<ResourceColumn>  $columns
     * @return list<array{key: string, label: string, sortable: bool}>
     */
    private function columnHeaders(AdminResource $resource, array $columns): array
    {
        $headers = [];

        foreach ($columns as $column) {
            $headers[] = [
                'key' => $column->key,
                'label' => $column->label,
                'sortable' => in_array($column->key, $resource->sortable(), true),
            ];
        }

        return $headers;
    }

    /**
     * The latest failed deliveries across every organization, for the webhook
     * endpoints page's side panel.
     *
     * @return list<array{id: string, organization_id: string, status: string, attempt: int, created_at: string}>
     */
    private function recentFailures(): array
    {
        $failures = [];

        // Cross-organization by design, read under the admin request's bypass.
        $deliveries = RowSecurity::bypass(fn () => WebhookDelivery::withoutOrganizationScope()
            ->whereIn('status', ['failed', 'blocked'])
            ->latest()
            ->take(10)
            ->get());

        foreach ($deliveries as $delivery) {
            $failures[] = [
                'id' => $delivery->id,
                'organization_id' => $delivery->organization_id,
                'status' => $delivery->status,
                'attempt' => $delivery->attempt,
                'created_at' => (string) $delivery->created_at,
            ];
        }

        return $failures;
    }
}
