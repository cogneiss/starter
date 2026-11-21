<?php

declare(strict_types=1);

/**
 * The committed agent configs keep secrets out of a model's context and put a
 * human in front of every push: `.claude/settings.json` for Claude Code,
 * `.codex/config.toml` and `.codex/rules/default.rules` for Codex, and
 * `opencode.json` for OpenCode.
 *
 * This test reads the files; it does not run the tools. It pins each key so a
 * quiet edit that loosens one goes red, and every control it guards has a patch
 * in `tests/Mutations/agent-*.patch` that `bin/prove-control.sh` uses to show
 * the case fails without it. What each tool actually does with these keys was
 * measured once and is recorded in `todo/roadmap-verification.md` under Item 2.
 */

/**
 * @return array<mixed>
 */
function agentJson(string $path): array
{
    $decoded = json_decode((string) file_get_contents(base_path($path)), true, flags: JSON_THROW_ON_ERROR);

    return is_array($decoded) ? $decoded : [];
}

/**
 * The non-comment lines of `.codex/config.toml`, grouped by table. Top-level
 * keys sit under ''. PHP ships no TOML parser, and these keys are flat strings
 * and booleans, so a trimmed line is the value.
 *
 * @return array<string, list<string>>
 */
function codexConfigTables(): array
{
    $tables = ['' => []];
    $table = '';

    foreach (explode("\n", (string) file_get_contents(base_path('.codex/config.toml'))) as $line) {
        $line = mb_trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (preg_match('/^\[(.+)\]$/', $line, $matches) === 1) {
            $table = $matches[1];
            $tables[$table] = [];

            continue;
        }

        $tables[$table][] = $line;
    }

    return $tables;
}

/**
 * The needles `$haystack` lacks, so a red run names what went missing.
 *
 * @param  list<string>  $needles
 * @return list<string>
 */
function missingFrom(array $needles, mixed $haystack): array
{
    $haystack = is_array($haystack) ? $haystack : [];

    return array_values(array_filter($needles, fn (string $needle): bool => ! in_array($needle, $haystack, true)));
}

// Each assertion repeats its case name as the failure message. Under an agent
// Pest reports a failure as JSON with the case name in snake case, and
// `bin/prove-control.sh` matches its case pattern against that line.

it('denies a Claude read of .env and .env.local', function (): void {
    expect(missingFrom(['Read(./.env)', 'Read(./.env.local)'], data_get(agentJson('.claude/settings.json'), 'permissions.deny')))
        ->toBe([], 'denies a Claude read of .env and .env.local');
});

it('asks before a Claude git push', function (): void {
    expect(missingFrom(['Bash(git push *)'], data_get(agentJson('.claude/settings.json'), 'permissions.ask')))
        ->toBe([], 'asks before a Claude git push');
});

it('sandboxes Claude sessions and fails closed', function (): void {
    // The push runs outside the sandbox so it can reach the git hooks and
    // credentials; the ask above is what puts a human in front of it.
    expect(data_get(agentJson('.claude/settings.json'), 'sandbox'))->toMatchArray([
        'enabled' => true,
        'failIfUnavailable' => true,
        'excludedCommands' => ['git push *'],
    ], 'sandboxes Claude sessions and fails closed');
});

it('runs Codex workspace-write with on-request approval and network', function (): void {
    $tables = codexConfigTables();
    $message = 'runs Codex workspace-write with on-request approval and network';

    expect(missingFrom(['sandbox_mode = "workspace-write"', 'approval_policy = "on-request"'], $tables['']))->toBe([], $message)
        ->and($tables['sandbox_workspace_write'] ?? [])->toBe(['network_access = true'], $message);
});

it('prompts before every Codex git push', function (): void {
    $lines = array_map(trim(...), explode("\n", (string) file_get_contents(base_path('.codex/rules/default.rules'))));

    expect(missingFrom(['pattern = ["git", "push"],', 'decision = "prompt",'], $lines))
        ->toBe([], 'prompts before every Codex git push');
});

it('denies OpenCode a read of .env files but not .env.example', function (): void {
    // OpenCode applies the last matching rule, so the order is part of the rule.
    expect(data_get(agentJson('opencode.json'), 'permission.read'))->toBe([
        '*' => 'allow',
        '*.env' => 'deny',
        '*.env.*' => 'deny',
        '*.env.example' => 'allow',
    ], 'denies OpenCode a read of .env files but not .env.example');
});

it('asks before an OpenCode git push', function (): void {
    expect(data_get(agentJson('opencode.json'), 'permission.bash'))->toBe([
        '*' => 'allow',
        'git push' => 'ask',
        'git push *' => 'ask',
    ], 'asks before an OpenCode git push');
});
