<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\AcceptOrganizationInvitation;
use App\Actions\CreateOrganization;
use App\Actions\CreateOrganizationInvitation;
use App\Actions\CreateUser;
use App\Actions\DecideWaitlistEntry;
use App\Actions\DeleteUser;
use App\Actions\GrantAiCredits;
use App\Actions\GrantSupportAccess;
use App\Actions\JoinWaitlist;
use App\Actions\UpdateOrganization;
use App\Actions\UpdateOrganizationSecurity;
use App\Enums\WaitlistStatus;
use App\Models\Organization;
use App\Models\SavedSearch;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sample data for a local database: three organizations with members, pending
 * invitations, saved searches, AI credit, a support-access grant and waitlist
 * entries. Everything goes through the same actions the app uses, so the audit
 * hash chain stays valid. No API tokens or webhook secrets are created.
 *
 * Run it with `php artisan db:seed --class=DemoSeeder`. It refuses in
 * production and, once demo users exist, until `DEMO_RESET=1` is set.
 */
final class DemoSeeder extends Seeder
{
    private const string PASSWORD = 'password';

    private const string EMAIL_PATTERN = 'demo-%@example.com';

    /**
     * @var list<string>
     */
    private array $emails = [];

    public function __construct(
        private readonly CreateUser $users,
        private readonly CreateOrganization $organizations,
        private readonly CreateOrganizationInvitation $invitations,
        private readonly AcceptOrganizationInvitation $accept,
        private readonly UpdateOrganization $update,
        private readonly UpdateOrganizationSecurity $security,
        private readonly GrantAiCredits $credits,
        private readonly GrantSupportAccess $support,
        private readonly JoinWaitlist $waitlist,
        private readonly DecideWaitlistEntry $decide,
        private readonly OrganizationContext $context,
    ) {}

    public function run(): void
    {
        throw_if(app()->isProduction(), RuntimeException::class, 'The demo seeder does not run in production.');

        $this->guardAgainstRerun();

        // Invitations and approvals notify by mail; a demo run must not send any.
        Config::set('mail.default', 'array');

        $this->call(RoleTemplateSeeder::class);

        $plan = [
            ['name' => 'Demo Acme', 'slug' => 'acme', 'members' => 4],
            ['name' => 'Demo Globex', 'slug' => 'globex', 'members' => 6],
            ['name' => 'Demo Initech', 'slug' => 'initech', 'members' => 3],
        ];

        $owners = [];

        foreach ($plan as $index => $definition) {
            $owners[] = $this->seedOrganization($definition, $index);
        }

        $this->joinWaitlist($owners[0]);

        $this->announce();
    }

    /**
     * @param  array{name: string, slug: string, members: int}  $definition
     */
    private function seedOrganization(array $definition, int $index): User
    {
        $owner = $this->user(sprintf('demo-%s-owner@example.com', $definition['slug']), sprintf('%s Owner', $definition['name']));
        $organization = $this->organizations->handle($owner, $definition['name']);

        $this->context->runAs($organization, function () use ($organization, $owner, $definition): void {
            for ($member = 1; $member <= $definition['members']; $member++) {
                $role = $member === 1 ? 'Admin' : 'Member';
                $email = sprintf('demo-%s-%s%d@example.com', $definition['slug'], mb_strtolower($role), $member);

                $invitation = $this->invitations->handle($organization, $owner, $email, $role);
                $this->accept->handle($invitation, $this->user($email, sprintf('%s %s %d', $definition['name'], $role, $member)));
            }

            $this->invitations->handle($organization, $owner, sprintf('demo-%s-pending@example.com', $definition['slug']), 'Member');
        });

        $this->emails[] = sprintf('demo-%s-pending@example.com (invited, no account yet)', $definition['slug']);

        $this->context->runAs($organization, function () use ($owner, $organization, $index): void {
            $this->seedSavedSearches($owner);

            $this->credits->handle($organization, 5_000_000, 'Demo credit');

            if ($index === 0) {
                $this->support->handle($owner, 24, 'Demo support access');
            }
        });

        $this->applySettings($organization, $index);

        return $owner;
    }

    private function seedSavedSearches(User $owner): void
    {
        foreach (['Active members', 'Admins'] as $position => $name) {
            SavedSearch::query()->create([
                'user_id' => $owner->id,
                'resource' => 'organization-members',
                'name' => $name,
                'query' => ['q' => $position === 0 ? 'demo' : 'admin'],
                'is_default' => $position === 0,
            ]);
        }
    }

    private function applySettings(Organization $organization, int $index): void
    {
        if ($index === 0) {
            $this->update->handle($organization, ['brand_primary_color' => '#0f766e', 'brand_accent_color' => '#f59e0b']);
        } elseif ($index === 1) {
            $this->security->handle($organization, [['cidr' => '203.0.113.0/24', 'label' => 'Office']], 30);
        }
    }

    private function guardAgainstRerun(): void
    {
        if (! User::query()->where('email', 'like', self::EMAIL_PATTERN)->exists()) {
            return;
        }

        throw_unless(getenv('DEMO_RESET') === '1', RuntimeException::class, 'Demo users already exist. Set DEMO_RESET=1 to replace them.');

        $this->reset();
    }

    /**
     * Remove the demo users and every organization only they belong to,
     * together with that organization's audit rows and chain. The demo data is
     * disposable, so its chain is dropped whole instead of being left cut.
     */
    private function reset(): void
    {
        $demoOrganizations = Organization::query()->withTrashed()
            ->whereHas('users', fn (Builder $query) => $query->where('email', 'like', self::EMAIL_PATTERN))
            ->whereDoesntHave('users', fn (Builder $query) => $query->where('email', 'not like', self::EMAIL_PATTERN))
            ->pluck('id');

        DB::transaction(function () use ($demoOrganizations): void {
            DB::table('waitlist_entries')->where('email', 'like', 'demo-waitlist-%@example.com')->delete();

            $delete = resolve(DeleteUser::class);

            User::query()->where('email', 'like', self::EMAIL_PATTERN)->each(fn (User $user) => $delete->handle($user));

            DB::table('activity_log')->whereIn('organization_id', $demoOrganizations)->delete();
            DB::table('audit_chains')->whereIn('organization_id', $demoOrganizations)->delete();
            Organization::query()->withTrashed()->whereIn('id', $demoOrganizations)->forceDelete();
        });
    }

    private function user(string $email, string $name): User
    {
        $this->emails[] = $email;

        // CreateUser records acceptance of the legal documents for every account,
        // so these demo users hold acceptance rows although nobody saw the pages.
        return $this->users->handle(['name' => $name, 'email' => $email, 'email_verified_at' => now()], self::PASSWORD);
    }

    private function joinWaitlist(User $admin): void
    {
        foreach (['approved' => WaitlistStatus::Approved, 'rejected' => WaitlistStatus::Rejected, 'pending' => null] as $slug => $decision) {
            $email = sprintf('demo-waitlist-%s@example.com', $slug);
            $this->waitlist->handle($email, sprintf('Demo waitlist %s', $slug));

            if ($decision instanceof WaitlistStatus) {
                $this->decide->handle($admin, WaitlistEntry::query()->where('email', $email)->sole(), $decision);
            }
        }
    }

    private function announce(): void
    {
        $this->command?->info(sprintf('Demo data created. Sign in with any of these, password "%s":', self::PASSWORD));

        foreach ($this->emails as $email) {
            $this->command?->line('  '.$email);
        }
    }
}
