<?php

declare(strict_types=1);

use App\Contracts\SmsSender;
use App\Models\Organization;
use App\Models\User;

it('confirms the phone number with a texted code', function (): void {
    config()->set('phone.verification.enabled', true);

    $sender = new class implements SmsSender
    {
        public string $message = '';

        public function isAvailable(): bool
        {
            return true;
        }

        public function send(string $to, string $message): void
        {
            $this->message = $message;
        }
    };

    $this->app->instance(SmsSender::class, $sender);

    $user = User::factory()->forOrganization(Organization::factory()->create())->create(['phone' => '+31612345678']);
    $this->actingAs($user);

    $page = visit('/settings/profile')->wait(1);

    $page->click('[data-test="phone-send-code"]')
        ->wait(2)
        ->assertPresent('[data-test="phone-code-input"]');

    preg_match('/code: (\d{6})/', $sender->message, $matches);

    $page->fill('[data-test="phone-code-input"]', $matches[1])
        ->click('[data-test="phone-verify"]')
        ->wait(2);

    // The signed-in user object lives on across the browser's requests, and the
    // update is a query, so the test reloads the row before the page is read again.
    $user->refresh();

    $page->navigate('/settings/profile')
        ->wait(1)
        ->assertPresent('[data-test="phone-verified"]')
        ->assertNoAccessibilityIssues()
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
});
