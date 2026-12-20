<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Goto_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeVisitorAbstract;

/**
 * Scores one function-like per the SonarSource cognitive complexity paper.
 *
 * B1: structures that shorten several statements are free. B2: +1 for each break
 * in the linear flow. B3: a flow structure also costs its nesting depth.
 */
final class ComplexityVisitor extends NodeVisitorAbstract
{
    /**
     * Flow structures: +1, plus the current nesting depth, and they deepen it.
     *
     * @var array<class-string<Node>, string>
     */
    private const array FLOW = [
        If_::class => 'if',
        Switch_::class => 'switch',
        Match_::class => 'match',
        For_::class => 'for',
        Foreach_::class => 'foreach',
        While_::class => 'while',
        Do_::class => 'do-while',
        Catch_::class => 'catch',
        Ternary::class => 'ternary',
    ];

    /**
     * Closures and arrow functions cost nothing but deepen the nesting, and their
     * body counts toward the enclosing function.
     *
     * @var list<class-string<Node>>
     */
    private const array DEEPENING = [Closure::class, ArrowFunction::class];

    /**
     * @var array<class-string<BinaryOp>, string>
     */
    private const array BOOLEAN = [
        BooleanAnd::class => '&&',
        BooleanOr::class => '||',
        LogicalAnd::class => 'and',
        LogicalOr::class => 'or',
    ];

    private int $nesting = 0;

    /**
     * @var list<Contributor>
     */
    private array $contributors = [];

    /**
     * @var array<int, true>
     */
    private array $continuations = [];

    /**
     * @param  array<Node>  $nodes
     */
    public function beforeTraverse(array $nodes): null
    {
        $this->nesting = 0;
        $this->contributors = [];
        $this->continuations = [];

        return null;
    }

    public function enterNode(Node $node): null
    {
        if (isset(self::FLOW[$node::class])) {
            $this->add(self::FLOW[$node::class], $node, 1 + $this->nesting, $this->nesting > 0);
            $this->nesting++;
        } elseif (in_array($node::class, self::DEEPENING, true)) {
            $this->nesting++;
        } elseif ($node instanceof BinaryOp && isset(self::BOOLEAN[$node::class])) {
            $this->enterBooleanOperator($node);
        } else {
            $this->enterFlatIncrement($node);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if (isset(self::FLOW[$node::class]) || in_array($node::class, self::DEEPENING, true)) {
            $this->nesting--;
        }

        return null;
    }

    /**
     * @return list<Contributor>
     */
    public function contributors(): array
    {
        return $this->contributors;
    }

    private function add(string $construct, Node $node, int $points, bool $nested = false): void
    {
        $this->contributors[] = new Contributor($construct, $node->getStartLine(), $points, $nested);
    }

    /**
     * B1: a run of the same operator is one break, `$a && $b && $c` is +1.
     */
    private function enterBooleanOperator(BinaryOp $operator): void
    {
        if (! isset($this->continuations[spl_object_id($operator)])) {
            $this->add(self::BOOLEAN[$operator::class].' chain', $operator, 1);
        }

        foreach ([$operator->left, $operator->right] as $operand) {
            if ($operand::class === $operator::class) {
                $this->continuations[spl_object_id($operand)] = true;
            }
        }
    }

    /**
     * Costs 1 wherever it sits: else, elseif, goto, and break or continue that
     * jump out of more than the innermost loop.
     */
    private function enterFlatIncrement(Node $node): void
    {
        $construct = match (true) {
            $node instanceof ElseIf_ => 'elseif',
            $node instanceof Else_ => 'else',
            $node instanceof Goto_ => 'goto',
            $node instanceof Break_ && $node->num instanceof Expr => 'break N',
            $node instanceof Continue_ && $node->num instanceof Expr => 'continue N',
            default => null,
        };

        if ($construct !== null) {
            $this->add($construct, $node, 1);
        }
    }
}
