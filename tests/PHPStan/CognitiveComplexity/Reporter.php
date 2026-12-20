<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

/**
 * Ranks every function and method under some paths by cognitive complexity,
 * with the limit that applies to each. A report, never a gate.
 */
final readonly class Reporter
{
    public function __construct(
        private Analyzer $analyzer,
        private Configuration $configuration,
        private LimitResolver $limits,
        private string $root,
    ) {}

    /**
     * @param  list<string>  $paths
     * @return list<array{symbol: string, file: string, line: int, score: int, limit: int}>
     */
    public function top(array $paths, int $count): array
    {
        $entries = [];

        foreach ($this->files($paths) as $file) {
            $entries = [...$entries, ...$this->entries($file)];
        }

        usort($entries, static fn (array $a, array $b): int => [$b['score'], $a['file'], $a['line']] <=> [$a['score'], $b['file'], $b['line']]);

        return array_slice($entries, 0, max(0, $count));
    }

    /**
     * @param  list<array{symbol: string, file: string, line: int, score: int, limit: int}>  $entries
     */
    public function text(array $entries): string
    {
        $lines = array_map(
            static fn (array $e): string => sprintf('%4d  (limit %d)  %s:%d  %s', $e['score'], $e['limit'], $e['file'], $e['line'], $e['symbol']),
            $entries,
        );

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function files(array $paths): array
    {
        $files = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                $files[] = $path;

                continue;
            }

            foreach (Finder::create()->files()->name('*.php')->in($path)->sortByName() as $found) {
                $files[] = $found->getPathname();
            }
        }

        return $files;
    }

    /**
     * @return list<array{symbol: string, file: string, line: int, score: int, limit: int}>
     */
    private function entries(string $file): array
    {
        try {
            $nodes = new ParserFactory()->createForHostVersion()->parse((string) file_get_contents($file)) ?? [];
        } catch (Error) {
            return [];
        }

        $collector = new class extends NodeVisitorAbstract
        {
            /** @var list<array{string, ClassMethod|Function_}> */
            public array $found = [];

            /** @var list<string> */
            private array $classes = [];

            public function enterNode(Node $node): null
            {
                if ($node instanceof ClassLike) {
                    $this->classes[] = $node->namespacedName?->toString() ?? 'class@anonymous';
                } elseif ($node instanceof ClassMethod) {
                    $last = array_key_last($this->classes);
                    $this->found[] = [($last === null ? '' : $this->classes[$last]).'::'.$node->name.'()', $node];
                } elseif ($node instanceof Function_) {
                    $this->found[] = [($node->namespacedName?->toString() ?? $node->name->toString()).'()', $node];
                }

                return null;
            }

            public function leaveNode(Node $node): null
            {
                if ($node instanceof ClassLike) {
                    array_pop($this->classes);
                }

                return null;
            }
        };
        new NodeTraverser(new NameResolver, $collector)->traverse($nodes);

        $relative = str_starts_with($file, $this->root.'/') ? mb_substr($file, mb_strlen($this->root) + 1) : $file;
        $entries = [];

        foreach ($collector->found as [$symbol, $node]) {
            $configured = $this->configuration->functionLimit($relative);
            $entries[] = [
                'symbol' => $symbol,
                'file' => $relative,
                'line' => $node->getStartLine(),
                'score' => $this->analyzer->score($node)->total,
                'limit' => $this->limits->resolve($node->attrGroups, $configured, $symbol)->limit,
            ];
        }

        return $entries;
    }
}
