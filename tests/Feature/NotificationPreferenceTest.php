<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Notification as Notifications;

/**
 * Per-channel preferences. They filter what a notification already offers and
 * can never add a channel it does not support, so a new channel reaches people
 * without a backfill and an opt-out survives one.
 */
function member(): User
{
    return User::factory()->forOrganization(Organization::factory()->create())->create();
}

/**
 * The matrix of every notification the kit offers, so the tests also hold in a
 * pruned tree that offers fewer.
 *
 * @return array<string, array<string, bool>>
 */
function preferenceMatrix(bool $mail, bool $database): array
{
    return collect(User::NOTIFICATION_CHANNELS)
        ->map(fn (array $channels): array => collect($channels)->mapWithKeys(fn (string $channel): array => [$channel => $channel === 'mail' ? $mail : $database])->all())
        ->all();
}

it('NotificationPreference shows every channel with nothing recorded as on', function (): void {
    $user = member();

    $this->actingAs($user)
        ->get(route('user-notification-preference.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('user-notification-preference/edit')
            ->where('preferences', preferenceMatrix(true, true)));
});

it('NotificationPreference stores an opt-out', function (): void {
    $user = member();

    $this->actingAs($user)
        ->from(route('user-notification-preference.edit'))
        ->patch(route('user-notification-preference.update'), collect(preferenceMatrix(false, true))
            ->map(fn (array $channels): array => array_map(fn (bool $on): string => $on ? '1' : '0', $channels))
            ->all())
        ->assertRedirect(route('user-notification-preference.edit'));

    expect($user->refresh()->notificationPreferences())->toBe(preferenceMatrix(false, true));
});

it('NotificationPreference rejects a missing channel', function (): void {
    $user = member();

    $this->actingAs($user)
        ->patch(route('user-notification-preference.update'), [
            'organization_invitation_notification' => ['mail' => '1'],
        ])
        ->assertSessionHasErrors('organization_invitation_notification.database');
});

it('NotificationPreference keeps an opted-out channel out of the delivery', function (): void {
    Notifications::fake();

    $user = member();

    $user->forceFill([
        'notification_preferences' => [
            'organization_invitation_notification' => ['mail' => false, 'database' => true],
        ],
    ])->save();

    $organization = $user->currentOrganization;
    expect($organization)->not->toBeNull();

    resolve(OrganizationContext::class)->runAs($organization, function () use ($organization, $user): void {
        $invitation = OrganizationInvitation::factory()->create([
            'organization_id' => $organization->id,
        ]);

        $user->notify(new OrganizationInvitationNotification($invitation, 'token'));
    });

    Notifications::assertSentTo(
        $user,
        OrganizationInvitationNotification::class,
        fn (OrganizationInvitationNotification $notification, array $channels): bool => $channels === ['database'],
    );
});
