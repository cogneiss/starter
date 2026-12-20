<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<FunctionLike>
 */
final readonly class FunctionLikeRule implements Rule
{
    public function __construct(
        private Analyzer $analyzer,
        private Configuration $configuration,
        private LimitResolver $limits,
    ) {}

    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof ClassMethod && ! $node instanceof Function_) {
            return [];
        }

        $name = $this->name($node, $scope);
        $resolved = $this->limits->resolve($node->attrGroups, $this->configuration->functionLimit($scope->getFile()), $name);
        $score = $this->analyzer->score($node);

        if ($score->total <= $resolved->limit) {
            return $resolved->errors;
        }

        $message = sprintf('Cognitive complexity for "%s" is %d, keep it under %d. %s', $name, $score->total, $resolved->limit, $score->explain());

        return [...$resolved->errors, RuleErrorBuilder::message($message)->identifier(Identifier::FunctionLike->value)->build()];
    }

    private function name(ClassMethod|Function_ $node, Scope $scope): string
    {
        $class = $node instanceof ClassMethod ? $scope->getClassReflection() : null;

        return ($class instanceof ClassReflection ? $class->getName().'::' : '').$node->name.'()';
    }
}
