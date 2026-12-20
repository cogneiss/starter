<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Enum_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final readonly class ClassLikeRule implements Rule
{
    public function __construct(
        private Analyzer $analyzer,
        private Configuration $configuration,
        private LimitResolver $limits,
    ) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getOriginalNode();

        if (! $class instanceof Class_ && ! $class instanceof Enum_) {
            return [];
        }

        $name = $node->getClassReflection()->getName();
        $resolved = $this->limits->resolve($class->attrGroups, $this->configuration->classLimit($scope->getFile()), $name);
        $methods = $this->analyzer->methodScores($class);
        $total = array_sum($methods);

        if ($total <= $resolved->limit) {
            return $resolved->errors;
        }

        $message = sprintf('Class cognitive complexity for "%s" is %d, keep it under %d. Heaviest methods: %s.', $name, $total, $resolved->limit, $this->heaviest($methods));

        return [...$resolved->errors, RuleErrorBuilder::message($message)->identifier(Identifier::ClassLike->value)->build()];
    }

    /**
     * @param  array<string, int>  $methods
     */
    private function heaviest(array $methods): string
    {
        arsort($methods);
        $parts = [];

        foreach (array_slice($methods, 0, 3, true) as $method => $score) {
            $parts[] = sprintf('%s() +%d', $method, $score);
        }

        return implode(', ', $parts);
    }
}
