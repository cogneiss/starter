<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\MembershipStatus;
use App\Models\Activity;
use App\Models\ApiToken;
use App\Models\ImpersonationLog;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Wildcard eloquent listener that writes the audit trail. Models in
 * config('audit.models') and config('audit.extra') are audited on create,
 * update and delete;
 * ImpersonationLog and LoginHistory keep their own tables and bridge one
 * activity entry on create, and ImpersonationLog one more when it ends. Created and deleted entries store no attribute
 * values — only updates store a redacted before/after of what changed —
 * so a secret written at creation never reaches the audit table.
 */
final class RecordModelActivity
{
    /** @var list<class-string<Model>> */
    private const array BRIDGED = [ImpersonationLog::class, LoginHistory::class];

    /**
     * @param  array{0: Model}  $payload
     */
    public function handle(string $event, array $payload): void
    {
        $model = $payload[0];

        if ($model instanceof Activity) {
            return;
        }

        $action = str($event)->between('eloquent.', ':')->value();

        if (in_array($model::class, self::BRIDGED, true)) {
            if ($action === 'created' || $this->endedImpersonation($model, $action)) {
                $this->recordBridge($model, $action);
            }

            return;
        }

        $audited = [...config()->array('audit.models'), ...config()->array('audit.extra')];

        if (! in_array($model::class, $audited, true)) {
            return;
        }

        $this->write($model, $action, $action === 'updated' ? $this->changes($model) : null);
    }

    private function endedImpersonation(Model $model, string $action): bool
    {
        return $model instanceof ImpersonationLog && $action === 'updated' && $model->wasChanged('ended_at');
    }

    private function recordBridge(Model $model, string $action): void
    {
        if ($model instanceof ImpersonationLog) {
            $this->insert($model, $action, null, $model->organization_id);

            return;
        }

        $organizationId = $model->getAttribute('organization_id')
            ?? resolve(OrganizationContext::class)->id();

        if ($organizationId === null && $model instanceof LoginHistory) {
            $organizationId = $model->user
                ?->memberships()
                ->where('status', MembershipStatus::Active)
                ->value('organization_id');
        }

        if (! is_string($organizationId)) {
            return;
        }

        $this->write($model, $action, null, $organizationId);
    }

    /**
     * @param  array{before: array<string, mixed>, after: array<string, mixed>}|null  $changes
     */
    private function write(Model $model, string $action, ?array $changes, ?string $organizationId = null): void
    {
        $organizationId ??= resolve(OrganizationContext::class)->id()
            ?? $model->getAttribute('organization_id');

        if (! is_string($organizationId)) {
            return;
        }

        $this->insert($model, $action, $changes, $organizationId);
    }

    /**
     * An impersonation is filed under the target's organization from its own
     * log, never the bound one, which at start is the admin's. A target with
     * no organization gets a platform-level row (null organization) that only
     * the admin control plane reads. The save is quiet because the creating
     * hook would otherwise fill that null from the bound organization.
     *
     * @param  array{before: array<string, mixed>, after: array<string, mixed>}|null  $changes
     */
    private function insert(Model $model, string $action, ?array $changes, ?string $organizationId): void
    {
        new Activity()->forceFill([
            'organization_id' => $organizationId,
            'log_name' => 'audit',
            'description' => $action.' '.class_basename($model),
            'subject_type' => $model->getMorphClass(),
            'subject_id' => $model->getKey(),
            'event' => $action,
            'causer_type' => Auth::user()?->getMorphClass(),
            'causer_id' => Auth::id(),
            'properties' => $this->withApiToken($this->withImpersonator($changes)),
        ])->saveQuietly();
    }

    /**
     * Stamps the impersonating admin on the row. The causer stays the person
     * being impersonated, the principal every tenant scope reads.
     *
     * @param  array{before: array<string, mixed>, after: array<string, mixed>}|null  $changes
     * @return array<string, mixed>|null
     */
    private function withImpersonator(?array $changes): ?array
    {
        $impersonatorId = resolve(Impersonation::class)->impersonatorId();

        return $impersonatorId === null ? $changes : [...$changes ?? [], 'impersonator_id' => $impersonatorId];
    }

    /**
     * Marks a change made through the API with `via: api` and the id of the
     * token that made it. The id is a row key, never the token itself.
     *
     * @param  array<string, mixed>|null  $properties
     * @return array<string, mixed>|null
     */
    private function withApiToken(?array $properties): ?array
    {
        $user = Auth::user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof ApiToken ? [...$properties ?? [], 'via' => 'api', 'token_id' => $token->id] : $properties;
    }

    /**
     * Redacted before/after of the changed attributes only. Attribute names in
     * config('audit.redact') are omitted entirely — neither name nor value
     * reaches the stored payload.
     *
     * @return array{before: array<string, mixed>, after: array<string, mixed>}
     */
    private function changes(Model $model): array
    {
        $redacted = array_filter(config()->array('audit.redact'), is_string(...));

        $changed = collect($model->getChanges())
            ->except([$model->getUpdatedAtColumn() ?? 'updated_at', ...$redacted]);

        return [
            'before' => $changed->map(fn (mixed $value, string $key): mixed => $model->getOriginal($key))->all(),
            'after' => $changed->all(),
        ];
    }
}
