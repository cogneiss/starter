<?php

declare(strict_types=1);

use App\Actions\ReserveAiCredits;
use App\Actions\SettleAiReservation;
use App\Ai\Middleware\EnforceQuota;
use App\Ai\Middleware\RecordAudit;
use App\Enums\AiReservationStatus;
use App\Exceptions\AiQuotaExceededException;
use App\Models\AiAuditLog;
use App\Models\AiCreditReservation;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Tests\Fixtures\Ai\KernelFixtureAgent;

/**
 * @return array{0: User, 1: Organization}
 */
function reservationMember(): array
{
    $membership = OrganizationMembership::factory()->create();

    return [$membership->user, $membership->organization];
}

function reservationStep(Agent $agent, string $runId, int $number = 0): PendingStep
{
    return new PendingStep(
        number: $number,
        isFinalStep: false,
        provider: 'anthropic',
        model: 'claude-haiku-5-5',
        instructions: null,
        messages: [new UserMessage('Say hello.')],
        tools: [],
        schema: null,
        options: new TextGenerationOptions(agent: $agent),
        invocationId: $runId,
    );
}

/**
 * @return Collection<int, AiCreditReservation>
 */
function reservationsOf(Organization $organization): mixed
{
    return resolve(OrganizationContext::class)->runAs($organization, fn () => AiCreditReservation::query()->get());
}

it('holds an estimate while a run is in flight and settles it with the real charge', function (): void {
    [$user, $organization] = reservationMember();

    KernelFixtureAgent::fake(['Answered.'])->preventStrayPrompts();

    new KernelFixtureAgent($user, $organization)->prompt('Say hello.');

    $reservation = reservationsOf($organization)->sole();

    expect($reservation->status)->toBe(AiReservationStatus::Settled)
        ->and($reservation->settled_at)->not->toBeNull()
        ->and($reservation->amount_micros)->toBe(config()->integer('ai.quotas.reservation_micros'))
        ->and($reservation->user_id)->toBe($user->id);
});

it('keeps the hold through a step that asks for a tool and settles on the last one', function (): void {
    [$user, $organization] = reservationMember();

    $agent = new KernelFixtureAgent($user, $organization);
    resolve(ReserveAiCredits::class)->handle($organization, $user, 'run-loop');

    $tooling = new StepResponse('', [new ToolCall('id', 'lookup', [])], FinishReason::ToolCalls, new TextUsage(1, 1), new Meta('anthropic', 'claude-haiku-5-5'));
    $final = new StepResponse('Done.', [], FinishReason::Stop, new TextUsage(1, 1), new Meta('anthropic', 'claude-haiku-5-5'));

    resolve(RecordAudit::class)->handle(reservationStep($agent, 'run-loop', 0), fn (): StepResult => new StepResult($tooling))->response();

    expect(reservationsOf($organization)->sole()->status)->toBe(AiReservationStatus::Held);

    resolve(RecordAudit::class)->handle(reservationStep($agent, 'run-loop', 1), fn (): StepResult => new StepResult($final))->response();

    expect(reservationsOf($organization)->sole()->status)->toBe(AiReservationStatus::Settled);
});

it('refuses the second reservation when two holds together cross the budget', function (): void {
    [$user, $organization] = reservationMember();

    config()->set('ai.quotas.org_budget_micros_per_month', 1_000_000);
    config()->set('ai.quotas.reservation_micros', 600_000);

    $reserve = resolve(ReserveAiCredits::class);

    expect($reserve->handle($organization, $user, 'run-a'))->toBeNull()
        ->and($reserve->handle($organization, $user, 'run-b'))->toBe('This organization has spent its AI budget for the month.');

    expect(reservationsOf($organization))->toHaveCount(1)
        ->and(reservationsOf($organization)->sole()->run_id)->toBe('run-a');
});

it('lets the next run in once the first hold is released', function (): void {
    [$user, $organization] = reservationMember();

    config()->set('ai.quotas.org_budget_micros_per_month', 1_000_000);
    config()->set('ai.quotas.reservation_micros', 600_000);

    $reserve = resolve(ReserveAiCredits::class);
    $reserve->handle($organization, $user, 'run-a');

    resolve(SettleAiReservation::class)->handle($organization, 'run-a', AiReservationStatus::Released);

    expect($reserve->handle($organization, $user, 'run-b'))->toBeNull();
});

/**
 * Two processes racing is not something one test process can stage, so the lock
 * is asserted from the queries, as ConfirmTokenLockTest does: the organization
 * row is read `for update` inside the transaction, before the hold is inserted.
 */
it('locks the organization row inside the transaction before it inserts the hold', function (): void {
    [$user, $organization] = reservationMember();

    $outside = DB::transactionLevel();

    /** @var list<array{sql: string, level: int}> $queries */
    $queries = [];

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = ['sql' => mb_strtolower($query->sql), 'level' => DB::transactionLevel()];
    });

    resolve(ReserveAiCredits::class)->handle($organization, $user, 'run-lock');

    $lock = collect($queries)->search(fn (array $q): bool => str_contains($q['sql'], 'from "organizations"') && str_contains($q['sql'], 'for update'));
    $insert = collect($queries)->search(fn (array $q): bool => str_starts_with($q['sql'], 'insert into "ai_credit_reservations"'));

    expect($lock)->not->toBeFalse()
        ->and($insert)->not->toBeFalse()
        ->and($lock)->toBeLessThan($insert)
        ->and($queries[$lock]['level'])->toBeGreaterThan($outside)
        ->and($queries[$insert]['level'])->toBe($queries[$lock]['level']);
})->group('pgvector');

it('does not count a hold past its expiry', function (): void {
    [$user, $organization] = reservationMember();

    config()->set('ai.quotas.org_budget_micros_per_month', 1_000_000);
    config()->set('ai.quotas.reservation_micros', 600_000);

    AiCreditReservation::factory()->create([
        'organization_id' => $organization->id,
        'amount_micros' => 900_000,
        'expires_at' => now()->subMinute(),
    ]);

    expect(resolve(ReserveAiCredits::class)->handle($organization, $user, 'run-fresh'))->toBeNull();
});

it('holds a replayed run once', function (): void {
    [$user, $organization] = reservationMember();

    $reserve = resolve(ReserveAiCredits::class);

    $reserve->handle($organization, $user, 'run-same');
    $reserve->handle($organization, $user, 'run-same');

    expect(reservationsOf($organization))->toHaveCount(1);
});

it('blocks a prompt whose estimate no longer fits and holds nothing for it', function (): void {
    [$user, $organization] = reservationMember();

    config()->set('ai.quotas.org_budget_micros_per_month', 100_000);
    config()->set('ai.quotas.reservation_micros', 600_000);

    KernelFixtureAgent::fake(['Never sent.'])->preventStrayPrompts();

    expect(fn (): mixed => new KernelFixtureAgent($user, $organization)->prompt('Say hello.'))
        ->toThrow(AiQuotaExceededException::class);

    expect(reservationsOf($organization))->toHaveCount(0);

    resolve(OrganizationContext::class)->set($organization);

    expect(AiAuditLog::query()->sole()->blocked_reason)->toBe('This organization has spent its AI budget for the month.');
});

it('releases the hold when the run throws', function (): void {
    [$user, $organization] = reservationMember();

    $agent = new KernelFixtureAgent($user, $organization);

    expect(fn (): mixed => resolve(EnforceQuota::class)->handle(
        reservationStep($agent, 'run-boom'),
        fn (): never => throw new RuntimeException('Provider down.'),
    ))->toThrow(RuntimeException::class, 'Provider down.');

    expect(reservationsOf($organization)->sole()->status)->toBe(AiReservationStatus::Released);
});

it('releases the hold when a later step throws', function (): void {
    [$user, $organization] = reservationMember();

    $agent = new KernelFixtureAgent($user, $organization);
    resolve(ReserveAiCredits::class)->handle($organization, $user, 'run-late');

    expect(fn (): mixed => resolve(RecordAudit::class)->handle(
        reservationStep($agent, 'run-late', 1),
        fn (): never => throw new RuntimeException('Provider down.'),
    ))->toThrow(RuntimeException::class);

    expect(reservationsOf($organization)->sole()->status)->toBe(AiReservationStatus::Released);
});

it('closes a hold once', function (): void {
    [$user, $organization] = reservationMember();

    resolve(ReserveAiCredits::class)->handle($organization, $user, 'run-once');

    $settle = resolve(SettleAiReservation::class);
    $settle->handle($organization, 'run-once');
    $settle->handle($organization, 'run-once', AiReservationStatus::Released);

    expect(reservationsOf($organization)->sole()->status)->toBe(AiReservationStatus::Settled);
});

it('relates a reservation to its member and drops the link when the member goes', function (): void {
    [$user, $organization] = reservationMember();

    $reservation = AiCreditReservation::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id]);

    expect($reservation->user->id)->toBe($user->id);

    $user->forceDelete();

    expect(AiCreditReservation::withoutOrganizationScope()->find($reservation->id)?->user_id)->toBeNull();
});
