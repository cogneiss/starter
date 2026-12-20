<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

/**
 * A file an agent reads as instructions can carry text a reviewer cannot see:
 * zero-width characters, bidirectional overrides and the Unicode tag block all
 * render as nothing. So the instruction files are scanned for those code
 * points, and `.mcp.json` is compared with a fixture so a new MCP server is a
 * reviewed change.
 *
 * Limit: this finds invisible characters, not hostile prose. Reading the diff
 * still decides that.
 */

/**
 * The UTF-8 byte forms of the refused code points. The scan runs on bytes so a
 * file that is not valid UTF-8 is still scanned.
 */
const INSTRUCTION_REFUSED_PATTERN = '/\xE2\x80[\x8B-\x8F\xAA-\xAE]|\xE2\x81[\xA0-\xA4\xA6-\xA9]|\xEF\xBB\xBF|\xF3\xA0[\x80-\x81][\x80-\xBF]|\x00/';

/**
 * @return list<string> one `path:line: U+XXXX` entry per refused character
 */
function instructionIntegrityFindings(string $root): array
{
    $files = [];

    foreach (['AGENTS.md', 'CLAUDE.md'] as $name) {
        if (is_file($root.'/'.$name)) {
            $files[] = $root.'/'.$name;
        }
    }

    $nested = Finder::create()->files()->in($root)->name('AGENTS.md')
        ->exclude(['vendor', 'node_modules', 'storage', 'public', '.git', '.claude/worktrees'])->ignoreDotFiles(false);

    foreach ($nested as $file) {
        $files[] = $file->getPathname();
    }

    foreach (['.ai', '.claude/skills', '.claude/hooks', '.githooks'] as $directory) {
        if (is_dir($root.'/'.$directory)) {
            foreach (Finder::create()->files()->in($root.'/'.$directory)->ignoreDotFiles(false) as $file) {
                $files[] = $file->getPathname();
            }
        }
    }

    $findings = [];

    foreach (array_unique($files) as $path) {
        $content = (string) file_get_contents($path);

        if (preg_match_all(INSTRUCTION_REFUSED_PATTERN, $content, $matches, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }

        foreach ($matches[0] as [$bytes, $offset]) {
            $line = mb_substr_count(mb_strcut($content, 0, $offset), "\n") + 1;
            $codePoint = $bytes === "\x00" ? 0 : mb_ord($bytes, 'UTF-8');

            $findings[] = sprintf('%s:%d: U+%04X', mb_ltrim(str_replace($root, '', $path), '/'), $line, $codePoint);
        }
    }

    sort($findings);

    return $findings;
}

it('finds no invisible or bidirectional character in an instruction file', function (): void {
    expect(instructionIntegrityFindings(base_path()))->toBe([]);
});

it('reports the file, line and code point of a refused character', function (): void {
    $root = sys_get_temp_dir().'/instruction-integrity-'.bin2hex(random_bytes(4));
    mkdir($root.'/.ai', 0777, true);
    file_put_contents($root.'/.ai/rule.md', "clean\nhidden \u{202E} text\n");
    file_put_contents($root.'/AGENTS.md', "tag \u{E0041}\n");
    file_put_contents($root.'/CLAUDE.md', "bom \u{FEFF}\n");
    file_put_contents($root.'/.ai/nul.md', "a\x00b\n");

    try {
        expect(instructionIntegrityFindings($root))->toBe([
            '.ai/nul.md:1: U+0000',
            '.ai/rule.md:2: U+202E',
            'AGENTS.md:1: U+E0041',
            'CLAUDE.md:1: U+FEFF',
        ]);
    } finally {
        foreach (['.ai/rule.md', '.ai/nul.md', 'AGENTS.md', 'CLAUDE.md'] as $file) {
            File::delete($root.'/'.$file);
        }

        rmdir($root.'/.ai');
        rmdir($root);
    }
});

it('passes an instruction file with ordinary text', function (): void {
    $root = sys_get_temp_dir().'/instruction-integrity-'.bin2hex(random_bytes(4));
    mkdir($root, 0777, true);
    file_put_contents($root.'/AGENTS.md', "plain \u{00E9} and \u{2014} text\n");

    try {
        expect(instructionIntegrityFindings($root))->toBe([]);
    } finally {
        File::delete($root.'/AGENTS.md');
        rmdir($root);
    }
});

it('keeps .mcp.json equal to the reviewed fixture', function (): void {
    $config = json_decode((string) file_get_contents(base_path('.mcp.json')), true, flags: JSON_THROW_ON_ERROR);
    $actual = [];

    foreach ($config['mcpServers'] as $name => $server) {
        $env = array_keys($server['env'] ?? []);
        sort($env);

        $actual[$name] = [
            'command' => $server['command'] ?? null,
            'args' => $server['args'] ?? [],
            'env' => $env,
            'disabled' => $server['disabled'] ?? false,
        ];
    }

    ksort($actual);

    $expected = json_decode((string) file_get_contents(base_path('tests/Fixtures/mcp-allowlist.json')), true, flags: JSON_THROW_ON_ERROR);
    ksort($expected);

    expect($actual)->toBe($expected);
});
