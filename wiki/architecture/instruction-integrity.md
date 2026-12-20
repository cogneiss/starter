---
title: Instruction-file integrity test
status: current
supersedes: []
code_refs:
    - tests/Unit/Conventions/InstructionIntegrityTest.php
    - tests/Fixtures/mcp-allowlist.json
    - bin/tamper-guard
    - .mcp.json
    - .github/CODEOWNERS
updated: 2026-12-21
---

# Instruction-file integrity test

A file an agent reads as instructions can hide text a reviewer cannot see.
Zero-width characters, bidirectional overrides and the Unicode tag block all
render as nothing, so a hostile line can ride along in a diff that looks clean.
`tests/Unit/Conventions/InstructionIntegrityTest.php` closes two such holes.

## Hidden characters

The test scans `AGENTS.md`, `CLAUDE.md`, every nested `AGENTS.md`, `.ai/`,
`.claude/skills/`, `.claude/hooks/` and `.githooks/` for these code points: U+200B
to U+200F, U+202A to U+202E, U+2060 to U+2064, U+2066 to U+2069, U+FEFF (a leading
byte-order mark is refused too), the U+E0000 to U+E007F tag block, and NUL. The
scan runs on UTF-8 bytes, so a file that is not valid UTF-8 is still checked. A
failure names the file, line and code point. A second case writes a temp file
with U+202E and asserts it is reported, with the scan root injected.

Known limit, from the file's own docblock: this finds invisible characters, not
hostile prose. Reading the diff still decides that.

## `.mcp.json` allowlist

`.mcp.json` is decoded and compared exactly with `tests/Fixtures/mcp-allowlist.json`:
server names, command, args, env keys and the `disabled` flag. The fixture holds
`laravel-boost` (enabled) and `starter-ai` (disabled). A new server therefore
fails the test until the fixture changes, and the fixture change is a reviewed
diff. This is what keeps a pull request from quietly adding an MCP server that
every agent session would start.

## Who may change the guard

`bin/tamper-guard` lists the test and the fixture among its protected files, so a
commit that edits them needs a `Gate-Change:` trailer giving the reason.
`.github/CODEOWNERS` covers them as well. The remote MCP endpoint did not touch
`.mcp.json` for this reason ([[domains/ai-mcp-server]]).
