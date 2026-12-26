<?php

declare(strict_types=1);

namespace App\Models;

use App\Billing\CashierBillingGateway;
use App\Enums\MembershipStatus;
use Carbon\CarbonInterface;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Billable;
use Stripe\Subscription as StripeSubscription;

/**
 * @property-read string $id
 * @property-read string $name
 * @property-read string $slug
 * @property-read bool $require_two_factor
 * @property-read int $two_factor_grace_days
 * @property-read bool $personal
 * @property string|null $stripe_id
 * @property-read string|null $brand_primary_color
 * @property-read string|null $brand_accent_color
 * @property-read list<array{cidr: string, label: string|null}>|null $allowed_ip_ranges
 * @property-read int|null $idle_timeout_minutes
 * @property string|null $logo_path
 * @property-read CarbonInterface $created_at
 * @property-read CarbonInterface $updated_at
 * @property-read CarbonInterface|null $deleted_at
 * @property-read Collection<int, OrganizationMembership> $memberships
 * @property-read Collection<int, User> $users
 * @property-read Collection<int, OrganizationDomain> $domains
 */
final class Organization extends Model
{
    use Billable;

    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    /**
     * The address Stripe sends receipts to: the owner's, or the earliest
     * active member's when the owner role has no holder.
     */
    public function stripeEmail(): ?string
    {
        $owner = $this->owners()->oldest()->first();
        $member = $owner ?? $this->users()->wherePivot('status', MembershipStatus::Active->value)->oldest('organization_memberships.created_at')->first();

        return $member?->email;
    }

    /**
     * Everyone holding a protected role in this organization.
     *
     * @return Builder<User>
     */
    public function owners(): Builder
    {
        $ownerIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.organization_id', $this->id)
            ->where('roles.protected', true)
            ->where('model_has_roles.model_type', new User()->getMorphClass())
            ->select('model_has_roles.model_id');

        return User::query()->whereIn('id', $ownerIds);
    }

    /**
     * Billing talks to Stripe only when keys are set and this organization
     * already has a customer there. Without either, no call is ever made.
     */
    public function billsThroughStripe(): bool
    {
        return filled(config('cashier.secret')) && $this->hasStripeId();
    }

    /**
     * Whether a subscription of the billing type is still open at Stripe: any
     * status but canceled or incomplete_expired. Cashier's valid() leaves out
     * unpaid, incomplete and past_due, yet those can still be retried or
     * charged, so a second checkout must not start beside them.
     */
    public function hasOpenSubscription(): bool
    {
        return $this->subscriptions()
            ->where('type', CashierBillingGateway::SUBSCRIPTION)
            ->whereNotIn('stripe_status', [StripeSubscription::STATUS_CANCELED, StripeSubscription::STATUS_INCOMPLETE_EXPIRED])
            ->exists();
    }

    /**
     * Whether a subscription of the billing type is active, and nothing less: a
     * trial has never been paid for, so it does not count.
     */
    public function hasActiveSubscription(): bool
    {
        return $this->subscriptions()
            ->where('type', CashierBillingGateway::SUBSCRIPTION)
            ->where('stripe_status', StripeSubscription::STATUS_ACTIVE)
            ->exists();
    }

    public function stripeName(): string
    {
        return $this->name;
    }

    /**
     * @return HasMany<OrganizationDomain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(OrganizationDomain::class);
    }

    /**
     * @return HasMany<OrganizationMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_memberships')
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * The public address of the logo, or null while the organization has none.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk('public')->url($this->logo_path);
    }

    public function cacheKey(string $name): string
    {
        return "org:{$this->id}:{$name}";
    }

    /**
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id' => 'string',
            'name' => 'string',
            'slug' => 'string',
            'require_two_factor' => 'boolean',
            'two_factor_grace_days' => 'integer',
            'personal' => 'boolean',
            'brand_primary_color' => 'string',
            'brand_accent_color' => 'string',
            'allowed_ip_ranges' => 'array',
            'idle_timeout_minutes' => 'integer',
            'logo_path' => 'string',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
