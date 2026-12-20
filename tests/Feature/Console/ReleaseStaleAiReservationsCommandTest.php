<?php

declare(strict_types=1);

use App\Enums\AiReservationStatus;
use App\Models\AiCreditReservation;
use Illuminate\Support\Facades\Artisan;

it('releases holds past their expiry in every organization and leaves live ones', function (): void {
    $stale = AiCreditReservation::factory()->count(2)->create(['expires_at' => now()->subMinute()]);
    $live = AiCreditReservation::factory()->create(['expires_at' => now()->addMinutes(5)]);
    $settled = AiCreditReservation::factory()->create([
        'expires_at' => now()->subHour(),
        'status' => AiReservationStatus::Settled,
        'settled_at' => now()->subHour(),
    ]);

    Artisan::call('ai:release-stale-reservations');

    $status = fn (AiCreditReservation $r): AiReservationStatus => AiCreditReservation::withoutOrganizationScope()->findOrFail($r->id)->status;

    expect($stale->map($status)->unique()->all())->toBe([AiReservationStatus::Released])
        ->and($status($live))->toBe(AiReservationStatus::Held)
        ->and($status($settled))->toBe(AiReservationStatus::Settled)
        ->and(Artisan::output())->toContain('Released 2 stale AI reservations.');
});
