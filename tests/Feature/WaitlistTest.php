<?php

declare(strict_types=1);

use App\Enums\WaitlistStatus;
use App\Models\Activity;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistApproved;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

function joinWaitlist(string $email, ?string $name = null)
{
    return test()->post(route('waitlist.store'), [
        '_friction' => frictionToken(),
        'email' => $email,
        'name' => $name,
    ]);
}

it('renders the public waitlist page', function (): void {
    $this->get(route('waitlist.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('waitlist/create'));
});

it('adds an address in lower case and answers with the generic thanks', function (): void {
    joinWaitlist('Ada@Example.com', 'Ada')->assertSessionHas('status', __('ui.waitlist.thanks'));

    $entry = WaitlistEntry::query()->sole();

    expect($entry->email)->toBe('ada@example.com')
        ->and($entry->name)->toBe('Ada')
        ->and($entry->status)->toBe(WaitlistStatus::Pending);
});

it('answers a duplicate, and a rejected address, exactly like a new one', function (): void {
    WaitlistEntry::factory()->rejected()->create(['email' => 'no@example.com']);

    joinWaitlist('no@example.com')->assertSessionHas('status', __('ui.waitlist.thanks'));
    joinWaitlist('new@example.com');
    joinWaitlist('new@example.com')->assertSessionHas('status', __('ui.waitlist.thanks'));

    expect(WaitlistEntry::query()->count())->toBe(2)
        ->and(WaitlistEntry::query()->where('email', 'no@example.com')->sole()->status)->toBe(WaitlistStatus::Rejected);
});

it('swallows a tripped friction check with the same answer and no row', function (): void {
    $this->post(route('waitlist.store'), ['_friction' => 'bad', 'email' => 'bot@example.com'])
        ->assertSessionHas('status', __('ui.waitlist.thanks'));

    expect(WaitlistEntry::query()->count())->toBe(0);
});

it('lets an admin approve an entry, mails a signed link and audits it', function (): void {
    Notification::fake();
    $admin = User::factory()->superAdmin()->create();
    $entry = WaitlistEntry::factory()->create(['email' => 'wait@example.com']);

    $this->actingAs($admin)
        ->patch(route('admin.waitlist.update', $entry), ['status' => 'approved'])
        ->assertRedirect();

    $entry->refresh();

    expect($entry->status)->toBe(WaitlistStatus::Approved)
        ->and($entry->decidedBy->is($admin))->toBeTrue()
        ->and($entry->decided_at)->not->toBeNull();

    Notification::assertSentOnDemand(WaitlistApproved::class, fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === 'wait@example.com');

    $audit = Activity::withoutOrganizationScope()->where('log_name', 'admin')->sole();
    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->properties['status'])->toBe('approved');
});

it('rejects an entry without mailing anyone and does not mail twice for a repeat approval', function (): void {
    Notification::fake();
    $admin = User::factory()->superAdmin()->create();
    $entry = WaitlistEntry::factory()->create();

    $this->actingAs($admin)->patch(route('admin.waitlist.update', $entry), ['status' => 'rejected']);
    expect($entry->refresh()->status)->toBe(WaitlistStatus::Rejected);
    Notification::assertNothingSent();

    $this->actingAs($admin)->patch(route('admin.waitlist.update', $entry), ['status' => 'approved']);
    $this->actingAs($admin)->patch(route('admin.waitlist.update', $entry), ['status' => 'approved']);

    Notification::assertSentOnDemandTimes(WaitlistApproved::class, 1);
});

it('refuses to set an entry back to pending', function (): void {
    $entry = WaitlistEntry::factory()->approved()->create();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->patch(route('admin.waitlist.update', $entry), ['status' => 'pending'])
        ->assertSessionHasErrors('status');
});

it('lists the entries newest first and filters by status', function (): void {
    WaitlistEntry::factory()->create(['email' => 'old@example.com', 'created_at' => now()->subDay()]);
    WaitlistEntry::factory()->create(['email' => 'new@example.com']);
    WaitlistEntry::factory()->approved()->create(['email' => 'done@example.com']);

    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get(route('admin.waitlist.index'))
        ->assertInertia(fn ($page) => $page->component('admin/waitlist')->has('entries', 3)->where('status', null));

    $this->actingAs($admin)->get(route('admin.waitlist.index', ['status' => 'approved']))
        ->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.email', 'done@example.com'));
});

it('is a 404 for anyone who is not a platform admin', function (): void {
    $entry = WaitlistEntry::factory()->create();
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('admin.waitlist.index'))->assertNotFound();
    $this->actingAs($member)->patch(route('admin.waitlist.update', $entry), ['status' => 'approved'])->assertNotFound();

    expect($entry->refresh()->status)->toBe(WaitlistStatus::Pending);
});

it('is a 404 for an unknown entry id', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->patch(route('admin.waitlist.update', '00000000-0000-4000-8000-000000000000'), ['status' => 'approved'])
        ->assertNotFound();
});

it('fills the register form from a valid signed link', function (): void {
    $link = URL::temporarySignedRoute('register', now()->addDay(), ['email' => 'Fill@Example.com']);

    $this->get($link)->assertInertia(fn ($page) => $page->where('email', 'fill@example.com'));
});

it('refuses a tampered signed link', function (): void {
    $link = URL::temporarySignedRoute('register', now()->addDay(), ['email' => 'fill@example.com']);

    $this->get(str_replace('fill%40example.com', 'other%40example.com', $link))->assertForbidden();
});

it('refuses an expired signed link', function (): void {
    $link = URL::temporarySignedRoute('register', now()->addMinute(), ['email' => 'fill@example.com']);

    $this->travel(2)->minutes();

    $this->get($link)->assertForbidden();
});

it('builds the approval mail around a signed register link', function (): void {
    $mail = new WaitlistApproved('wait@example.com')->toMail(new stdClass);

    expect($mail->actionUrl)->toContain('signature=')->toContain('wait%40example.com');
});
