<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\AppendToAuditChain;
use App\Concerns\BelongsToOrganization;
use App\Support\Analytics\Attributes\NoTrack;
use App\Support\OrganizationContext;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use LogicException;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * One audit entry. The organization global scope makes a cross-organization
 * audit read impossible at the query level, and the creating hook stamps
 * `organization_id` from the bound OrganizationContext at write time.
 *
 * Every row is chained onto the hash of the one before it (see
 * App\Actions\AppendToAuditChain), so an edit, a deletion or a re-ordering
 * shows up in audit:verify. Rows are append-only through the model; audit:prune
 * is the one sanctioned eraser and moves the chain's anchor when it runs.
 *
 * @property-read ?string $organization_id
 * @property-read ?string $previous_hash
 * @property-read ?string $hash
 */
#[NoTrack]
final class Activity extends SpatieActivity
{
    use BelongsToOrganization;

    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int|string, mixed>  $options
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new LogicException('activity_log is append-only — an audit row is never edited.');
    }

    public function delete(): bool
    {
        throw new LogicException('activity_log is append-only — only audit:prune removes rows.');
    }

    /**
     * The chain is picked before the trait's creating hook could run, so this
     * model stamps the bound organization itself, and only when the caller did
     * not name one: an explicit null (a platform row) stays on the platform chain.
     */
    public function stampsOrganizationOnCreate(): bool
    {
        return false;
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function performInsert(Builder $query): bool
    {
        if (! array_key_exists('organization_id', $this->getAttributes())) {
            $this->setAttribute('organization_id', resolve(OrganizationContext::class)->id());
        }

        return resolve(AppendToAuditChain::class)->handle($this, fn (): bool => parent::performInsert($query));
    }
}
