<?php

declare(strict_types=1);

use App\Actions\CreateConfirmToken;
use App\Ai\Middleware\RecordAudit;
use App\Models\AiAuditLog;
use App\Models\AiConfirmToken;
use App\Models\Organization;
use App\Models\User;
use App\Support\CurrentAiRun;
use App\Support\OrganizationContext;
use Inertia\Testing\AssertableInertia;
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

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->admin = User::factory()->forOrganization($this->organization, 'Admin')->create();
    $this->member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $this->colleague = User::factory()->forOrganization($this->organization, 'Member')->create();
});

function proposalFor(Organization $organization, User $user, array $attributes = []): AiConfirmToken
{
    return AiConfirmToken::factory()->for($organization)->for($user)->create($attributes);
}

function listedIds($response): array
{
    $ids = [];

    $response->assertInertia(function (AssertableInertia $page) use (&$ids): void {
        $ids = collect($page->toArray()['props']['proposals']['rows'])->pluck('id')->all();
    });

    return $ids;
}

it('lists only the proposals addressed to a member', function (): void {
    $mine = proposalFor($this->organization, $this->member);
    proposalFor($this->organization, $this->colleague);

    $response = $this->actingAs($this->member)->get(route('ai-proposal.index'))->assertOk();

    expect(listedIds($response))->toBe([$mine->id]);
});

it('lets an administrator see the organization proposals and none from another', function (): void {
    $one = proposalFor($this->organization, $this->member);
    $two = proposalFor($this->organization, $this->colleague);
    proposalFor(Organization::factory()->create(), User::factory()->create());

    $response = $this->actingAs($this->admin)->get(route('ai-proposal.index'))->assertOk();

    expect(listedIds($response))->toEqualCanonicalizing([$one->id, $two->id]);
});

it('filters the list by derived status', function (): void {
    $pending = proposalFor($this->organization, $this->member);
    $confirmed = proposalFor($this->organization, $this->member, ['consumed_at' => now()]);
    $expired = proposalFor($this->organization, $this->member, ['expires_at' => now()->subMinute()]);

    $ids = fn (string $status): array => listedIds(
        $this->actingAs($this->member)->get(route('ai-proposal.index', ['f' => ['status' => [$status]]]))->assertOk(),
    );

    expect($ids('pending'))->toBe([$pending->id])
        ->and($ids('confirmed'))->toBe([$confirmed->id])
        ->and($ids('expired'))->toBe([$expired->id]);
});

it('shows a proposal with the audit rows of its run', function (): void {
    $proposal = proposalFor($this->organization, $this->member, ['run_id' => 'run-42']);
    AiAuditLog::factory()->create(['organization_id' => $this->organization->id, 'run_id' => 'run-42']);
    AiAuditLog::factory()->create(['organization_id' => $this->organization->id, 'run_id' => 'run-other']);

    $this->actingAs($this->member)
        ->get(route('ai-proposal.show', $proposal->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('ai-proposal/show')
            ->where('proposal.id', $proposal->id)
            ->where('proposal.can_confirm', true)
            ->has('run', 1));
});

it('lets an administrator read but not confirm another member proposal', function (): void {
    $proposal = proposalFor($this->organization, $this->member);

    $this->actingAs($this->admin)
        ->get(route('ai-proposal.show', $proposal->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('proposal.can_confirm', false));

    expect($proposal->fresh()->consumed_at)->toBeNull();
});

it('answers 404 for a proposal of another organization or another member', function (): void {
    $foreign = proposalFor(Organization::factory()->create(), User::factory()->create());
    $colleagues = proposalFor($this->organization, $this->colleague);

    $this->actingAs($this->member)->get(route('ai-proposal.show', $foreign->id))->assertNotFound();
    $this->actingAs($this->member)->get(route('ai-proposal.show', $colleagues->id))->assertNotFound();

    resolve(OrganizationContext::class)->forget();
    $this->flushSession();

    $this->actingAs($this->admin)->get(route('ai-proposal.show', $foreign->id))->assertNotFound();
});

it('reads without writing anything', function (): void {
    $proposal = proposalFor($this->organization, $this->member);

    $this->actingAs($this->member)->get(route('ai-proposal.index'))->assertOk();
    $this->actingAs($this->member)->get(route('ai-proposal.show', $proposal->id))->assertOk();

    expect(AiConfirmToken::query()->count())->toBe(1)
        ->and($proposal->fresh()->consumed_at)->toBeNull();
});

it('stores the current run id on a new proposal, and null outside a run', function (): void {
    $create = fn (): AiConfirmToken => resolve(OrganizationContext::class)->runAs(
        $this->organization,
        fn (): AiConfirmToken => resolve(CreateConfirmToken::class)->handle(
            $this->admin,
            'invite-member',
            ['email' => 'x@example.com', 'role' => 'Member'],
        ),
    );

    expect($create()->run_id)->toBeNull();

    resolve(CurrentAiRun::class)->set('run-7');

    expect($create()->run_id)->toBe('run-7');
});

it('binds the run while tools may run and unbinds it after the last step', function (): void {
    $agent = new KernelFixtureAgent($this->admin, $this->organization);
    $step = fn (array $calls): StepResult => new StepResult(new StepResponse(
        'x',
        $calls,
        FinishReason::Stop,
        new TextUsage(1, 1),
        new Meta('anthropic', 'claude-haiku-5-5'),
    ));

    $pending = fn (int $number): PendingStep => new PendingStep(
        number: $number,
        isFinalStep: false,
        provider: 'anthropic',
        model: 'claude-haiku-5-5',
        instructions: null,
        messages: [new UserMessage('hi')],
        tools: [],
        schema: null,
        options: new TextGenerationOptions(agent: $agent),
        invocationId: 'run-9',
    );

    resolve(RecordAudit::class)->handle($pending(0), fn (): StepResult => $step([new ToolCall('1', 'list-records', [])]))->response();

    expect(resolve(CurrentAiRun::class)->id())->toBe('run-9');

    resolve(RecordAudit::class)->handle($pending(1), fn (): StepResult => $step([]))->response();

    expect(resolve(CurrentAiRun::class)->id())->toBeNull();
});
