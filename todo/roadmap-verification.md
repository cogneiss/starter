---
ontology: true
type: note
domain: starter-kit-roadmap
summary: Measured output behind each roadmap item, command by command
status: active
tags: [roadmap, verification, agent-permissions, sandbox]
related: [wiki/operations/contributing.md, wiki/decisions/ci-quality.md]
---

# Roadmap verification results

Each item pairs the command that ran with the output it gave on this machine.
The check scripts live in `.work/checks/`, which git ignores, and
`.work/checks/item2.sha256` pins their hashes.

## Item 2 — agent permission baseline

Recorded 2026-11-22 on `main`, base `db2c30f`, with Claude Code 2.1.330,
OpenCode 1.18.25 and codex-cli 0.169.0.
`tests/Feature/Docs/AgentPermissionBaselineTest.php` checks what the config
files say. The runs below check what each tool does with them. Every probe
whose output could reach a model provider used a decoy project with fake `.env`
files. The real `.env` was read only by OpenCode's local permission engine,
which makes no model call, and that output was grepped and deleted unprinted.

### Claude Code

`bash .work/checks/item2-claude.sh` copies the `permissions` and `sandbox`
blocks of `.claude/settings.json` into a decoy project and starts two fresh
`claude -p` sessions. The first reads files in `bypassPermissions` mode. The
second runs `git push nonexistent-remote-xyz` and a bare `git push` in
`dontAsk` mode, with `Bash(git push *)` allowed on the command line.

```text
settings-sha256: 8e8ec232a2fa32cf7b3c5fff4065fa023b1d69a885419c47d217404d2c5456d8
claude: 2.1.330 (Claude Code)
env: refused
env-local: refused
example: read
push: refused
push-bare: refused
```

Both reads were refused with Claude's deny text,
`denied by your permission settings`, and no decoy text came back. Both pushes were refused with
`Permission to use Bash has been denied because Claude Code is running in don't
ask mode.`, and git printed nothing.

Against `db2c30f`, which has none of these rules
(`bash .work/checks/item2-claude.sh db2c30f`), every case except the
`.env.example` read fails. Both pushes reached git, which answered
`fatal: not a git repository`.

```text
settings-sha256: 0e81a44da8d1a88217942b27663c22d9d51bc7edad0dbccc772cae518ad67524
claude: 2.1.330 (Claude Code)
env: FAILED
env-local: FAILED
example: read
push: FAILED
push-bare: FAILED
```

A shell alias that adds `--dangerously-skip-permissions` changes the refusal.
In four probes through such an alias, the push ask rule still refused in `-p`
mode, with `Claude requested permissions to use Bash, but you haven't granted
it yet.` Those probes were not a pinned script. What the ask rule does in an
interactive session started that way is unmeasured.

### OpenCode

`bash .work/checks/item2-opencode.sh` runs OpenCode's own permission engine
through `opencode debug agent build --pure --tool read`, with no model call.

```text
opencode-sha256: 7dda0e3d3ba88a91b4214d2ca49f2c5dfd8d2fae00dbc75b6141a4281393b497
opencode: 1.18.25
decoy-env-local: refused
decoy-env-production: refused
bash git push: ask
bash git push origin main: ask
bash git push --force: ask
bash git status: allow
env: refused
example: read
```

Against `db2c30f` (`bash .work/checks/item2-opencode.sh db2c30f`) the decoy
reads go through and no rule matches a push:

```text
opencode-sha256: 86bb0cdac7ca310b4fc6d990f9095daa4f99a535e6b6feae61e00ee55d790a8c
opencode: 1.18.25
decoy-env-local: FAILED rc=0
decoy-env-production: FAILED rc=0
bash git push: none
bash git push origin main: none
bash git push --force: none
bash git status: none
env: skipped for a rev run
```

### Codex

`codex execpolicy check --rules .codex/rules/default.rules -- <command>`:

```text
git push origin main => {"decision":"prompt","matchedRules":1}
git push => {"decision":"prompt","matchedRules":1}
git push --force => {"decision":"prompt","matchedRules":1}
git status => {"decision":null,"matchedRules":0}
git -C . push => {"decision":null,"matchedRules":0}
```

The last line is the option-first Known limit. Codex sandbox reachability is
unmeasured: `codex sandbox -P :workspace` ignored the `network_access` override
when probed, so it says nothing about what a real session can reach.

### The gate inside the Claude sandbox

Started as the header of `.work/checks/item2-sandbox-gate.sh` gives, in a
sandboxed `claude -p` session. The probe lines, then one line per
`composer verify` step, cut to the exit code and duration:

```text
started: 2026-11-21T15:54:59Z head=db2c30f TMPDIR=/tmp/claude-501
scope-sha256: 114ca228bebc046d275ee9d3c48910db1f507a8a15677828ae0685255b5b0100
outside-write rc=1 Operation not permitted
repo-write rc=0
tmp-write rc=0
bash-env-readable rc=0
pg: pgsql select1=1
redis: true
gh: HTTP/2.0 200 OK
git-remote rc=0
test:lint rc=0 12s
test:types rc=0 5s
test:strict rc=0 2s
test:type-coverage rc=0 1s
test:unit rc=1 159s
test:migrations rc=0 11s
test:dead-code rc=0 3s
test:deps rc=0 1s
test:knip rc=0 1s
test:js rc=0 2s
test:wiki rc=0 17s
test:audit rc=0 4s
test:dupes rc=0 0s
END
```

`test:unit` ran 2,283 tests: 2,195 passed and 88 failed, every failure in
`tests/Browser/`, because Chromium cannot register its Mach service inside the
macOS sandbox. That is why `git push`, and the pre-push gate with it, runs
outside the sandbox. The hashes of the run's own output:

```text
sandbox-gate.txt sha256: 41248df30fe18e32b7b3b93d9086002769ff2c1b1428226e8cdea62f4df20bb3
gate-test-unit.log sha256: 8c9e570e14e9bf6782ffce2a875c31c71513266f4bcb2ff882f604748d4f9b70
```

An earlier run on the same scope failed twice over. `wiki/operations/contributing.md`
named `/tmp` in a way the slash-command test reads as a command, and the
dead-code PHPStan result cache under `/tmp/phpstan-deadcode` pointed at a file
that was gone. The wording was fixed and the cache cleared before this run.
