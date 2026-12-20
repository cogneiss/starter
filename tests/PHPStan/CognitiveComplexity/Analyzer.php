<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeTraverser;

final class Analyzer
{
    public function score(FunctionLike $function): Score
    {
        $visitor = new ComplexityVisitor;
        new NodeTraverser($visitor)->traverse([$function]);

        $contributors = $visitor->contributors();

        return new Score(array_sum(array_map(static fn (Contributor $c): int => $c->points, $contributors)), $contributors);
    }

    /**
     * A class scores the sum of its own methods, keyed by method name.
     *
     * @return array<string, int>
     */
    public function methodScores(ClassLike $class): array
    {
        $scores = [];

        foreach ($class->getMethods() as $method) {
            $scores[$method->name->toString()] = $this->score($method)->total;
        }

        return $scores;
    }
}
