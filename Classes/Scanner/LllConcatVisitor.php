<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Scanner;

use PhpParser\Node\Expr\{Assign, ClassConstFetch, PropertyFetch, StaticPropertyFetch, Variable};
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\{Expr, InterpolatedStringPart};
use PhpParser\Node\{Identifier, Name, VarLikeIdentifier};
use PhpParser\Node\Scalar\{InterpolatedString, String_};
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\{Node, NodeVisitorAbstract};

use function array_key_exists;
use function count;
use function in_array;
use function is_string;

/**
 * LllConcatVisitor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllConcatVisitor extends NodeVisitorAbstract
{
    private const LLL_PREFIX = 'LLL:EXT:';

    /**
     * Maps variable name → resolved literal value, or null if the variable is
     * ambiguous (reassigned with a different value or assigned to a non-literal).
     *
     * @var array<string, string|null>
     */
    private array $varMap = [];

    /**
     * Literal assigned to each variable, by {@see spl_object_id()}, so a chain
     * led by the variable can cover it like a leading literal.
     *
     * @var array<string, int>
     */
    private array $varLiteralIds = [];

    /** @var list<array{0: string, 1: int, 2: int}> value, line, {@see spl_object_id()} of the literal */
    private array $directLiterals = [];

    /** @var list<array{0: list<Node>, 1: string|null, 2: int}> flattened chain, enclosing class short name, start line */
    private array $concats = [];

    /** @var array{resolved: list<array{0: string, 1: int}>, leading: list<array{0: string, 1: int}>, covered: array<int, true>}|null */
    private ?array $analysis = null;

    /**
     * Nested `Concat` nodes already covered by a recorded chain.
     *
     * @var array<int, true> keyed by {@see spl_object_id()}
     */
    private array $consumedConcats = [];

    /** @var list<string|null> short names of the classes currently being traversed, null for anonymous ones */
    private array $classStack = [];

    /**
     * @param string|null             $extensionKey when set, unresolvable operands sitting in
     *                                              the extension-key slot (directly after the
     *                                              ``LLL:EXT:`` prefix) are substituted with
     *                                              this key — covers the pervasive
     *                                              ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom
     * @param ClassConstantIndex|null $constants    when set, explicit
     *                                              ``ClassName::CONST`` operands are
     *                                              resolved against this extension-wide
     *                                              index — covers the pervasive
     *                                              ``Model::TABLE_NAME . '.field'`` TCA idiom
     */
    public function __construct(
        private readonly ?string $extensionKey = null,
        private readonly ?ClassConstantIndex $constants = null,
    ) {}

    public function enterNode(Node $node): null
    {
        if ($node instanceof ClassLike) {
            $this->enterClassLike($node);
        } elseif ($node instanceof Assign) {
            $this->recordAssignmentNode($node);
        } elseif ($node instanceof String_) {
            $this->recordStringLiteral($node);
        } elseif ($node instanceof Concat) {
            $this->recordConcat($node);
        } elseif ($node instanceof InterpolatedString) {
            $this->recordInterpolation($node);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof ClassLike) {
            array_pop($this->classStack);
        }

        return null;
    }

    /**
     * Complete literals and fully resolved chains. The leading literal of a chain
     * that cannot be resolved completely is left out: it is a prefix a runtime
     * value completes, see {@see getUnresolvedLeadingValues()}.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public function getCandidates(): iterable
    {
        $analysis = $this->analyse();
        foreach ($this->directLiterals as [$value, $line, $id]) {
            if (!isset($analysis['covered'][$id])) {
                yield [$value, $line];
            }
        }

        yield from $analysis['resolved'];
    }

    /**
     * For each chain that stays unresolvable (a runtime operand): the text
     * resolved up to the first operand that could not be, when it already
     * contains an ``LLL:EXT:`` reference.
     *
     * @return list<array{0: string, 1: int}>
     */
    public function getUnresolvedLeadingValues(): array
    {
        return $this->analyse()['leading'];
    }

    /**
     * @return array{resolved: list<array{0: string, 1: int}>, leading: list<array{0: string, 1: int}>, covered: array<int, true>}
     */
    private function analyse(): array
    {
        if (null !== $this->analysis) {
            return $this->analysis;
        }

        $resolved = [];
        $leading = [];
        $covered = [];
        foreach ($this->concats as [$operands, $enclosingClass, $line]) {
            [$value, $complete] = $this->resolveOperands($operands, $enclosingClass);
            if (!str_contains($value, self::LLL_PREFIX)) {
                continue;
            }
            if ($complete) {
                $resolved[] = [$value, $line];
                continue;
            }

            $leading[] = [$value, $line];
            $first = $operands[0];
            if ($first instanceof String_) {
                $covered[spl_object_id($first)] = true;
            } elseif ($first instanceof Variable && is_string($first->name) && isset($this->varLiteralIds[$first->name])) {
                $covered[$this->varLiteralIds[$first->name]] = true;
            }
        }

        return $this->analysis = ['resolved' => $resolved, 'leading' => $leading, 'covered' => $covered];
    }

    private function enterClassLike(ClassLike $node): void
    {
        // An anonymous class pushes null: `self::` inside it is not the outer class
        $this->classStack[] = $node->name instanceof Identifier ? $node->name->toString() : null;
    }

    private function recordAssignmentNode(Assign $node): void
    {
        if ($node->var instanceof Variable && is_string($node->var->name)) {
            $this->recordAssignment($node->var->name, $node->expr);
        }
    }

    private function recordStringLiteral(String_ $node): void
    {
        // Skip the vast majority of non-LLL literals ('input', 'select',
        // 'passthrough', …) that appear in TCA arrays — collecting them
        // would waste memory and force a second filter pass downstream.
        // `str_contains` (not `str_starts_with`) because TCA `showitem`
        // strings embed the reference after a marker prefix, e.g.
        // `--div--;LLL:EXT:…:key, field1` or `--palette--;;LLL:EXT:…:key`.
        if (str_contains($node->value, self::LLL_PREFIX)) {
            $this->directLiterals[] = [$node->value, $node->getStartLine(), spl_object_id($node)];
        }
    }

    /**
     * Records the operands of a `.` chain, once, from its outermost node.
     *
     * Recording nested spine nodes as well made a chain of n operands produce n
     * candidates, each of which was then flattened recursively — cubic in n, so
     * a generated file building a long string with `.` could stall the scan for
     * minutes. It also produced duplicate findings, because a truncated
     * sub-chain is not a value that exists at runtime.
     *
     * A `Concat` reached through some other node (a function argument, an array
     * element) is not on this chain's spine and is still recorded on its own.
     */
    private function recordConcat(Concat $node): void
    {
        if (isset($this->consumedConcats[spl_object_id($node)])) {
            return;
        }

        $operands = [];
        $stack = [$node];
        while ([] !== $stack) {
            $current = array_pop($stack);
            if (!$current instanceof Concat) {
                $operands[] = $current;
                continue;
            }
            $this->consumedConcats[spl_object_id($current)] = true;
            $stack[] = $current->right;
            $stack[] = $current->left;
        }

        $count = count($this->classStack);
        $this->concats[] = [$operands, $count > 0 ? $this->classStack[$count - 1] : null, $node->getStartLine()];
    }

    private function recordInterpolation(InterpolatedString $node): void
    {
        $count = count($this->classStack);
        $this->concats[] = [array_values($node->parts), $count > 0 ? $this->classStack[$count - 1] : null, $node->getStartLine()];
    }

    private function recordAssignment(string $varName, Expr $expr): void
    {
        if (!$expr instanceof String_) {
            $this->varMap[$varName] = null;

            return;
        }

        if (array_key_exists($varName, $this->varMap) && $this->varMap[$varName] !== $expr->value) {
            $this->varMap[$varName] = null;

            return;
        }

        $this->varMap[$varName] = $expr->value;
        $this->varLiteralIds[$varName] = spl_object_id($expr);
    }

    /**
     * @param list<Node> $operands in source order
     *
     * @return array{0: string, 1: bool} the text resolved so far, and whether every operand resolved
     */
    private function resolveOperands(array $operands, ?string $enclosingClass): array
    {
        $result = '';
        foreach ($operands as $operand) {
            $part = $this->resolveOperand($operand, $enclosingClass);
            if (null !== $part) {
                $result .= $part;
                continue;
            }

            // Unresolvable operand (class constant, dynamic expression, …).
            // Only tolerable in the extension-key slot directly after the
            // ``LLL:EXT:`` prefix, where the known extension key fills the gap.
            if (null !== $this->extensionKey && str_ends_with($result, self::LLL_PREFIX)) {
                $result .= $this->extensionKey;
                continue;
            }

            return [$result, false];
        }

        return [$result, true];
    }

    private function resolveOperand(Node $operand, ?string $enclosingClass): ?string
    {
        if ($operand instanceof String_ || $operand instanceof InterpolatedStringPart) {
            return $operand->value;
        }
        if ($operand instanceof Variable && is_string($operand->name)) {
            return $this->varMap[$operand->name] ?? null;
        }
        if ($operand instanceof ClassConstFetch) {
            return $this->resolveClassConstant($operand, $enclosingClass);
        }
        if ($operand instanceof StaticPropertyFetch) {
            return $this->resolveStaticProperty($operand, $enclosingClass);
        }
        if ($operand instanceof PropertyFetch) {
            return $this->resolveInstanceProperty($operand, $enclosingClass);
        }

        return null;
    }

    private function resolveClassConstant(ClassConstFetch $fetch, ?string $enclosingClass): ?string
    {
        if (null === $this->constants || !$fetch->name instanceof Identifier) {
            return null;
        }
        $class = $this->resolveClassName($fetch->class, $enclosingClass);
        if (null === $class) {
            return null;
        }

        return $this->constants->lookup($class, $fetch->name->toString());
    }

    private function resolveStaticProperty(StaticPropertyFetch $fetch, ?string $enclosingClass): ?string
    {
        if (null === $this->constants || !$fetch->name instanceof VarLikeIdentifier) {
            return null;
        }
        $class = $this->resolveClassName($fetch->class, $enclosingClass);
        if (null === $class) {
            return null;
        }

        return $this->constants->lookupProperty($class, $fetch->name->toString());
    }

    /**
     * `$this->prop` with a literal default. A subclass or the constructor may
     * overwrite it, which is the same risk as for the static properties.
     */
    private function resolveInstanceProperty(PropertyFetch $fetch, ?string $enclosingClass): ?string
    {
        if (null === $this->constants || null === $enclosingClass || !$fetch->name instanceof Identifier) {
            return null;
        }
        if (!$fetch->var instanceof Variable || 'this' !== $fetch->var->name) {
            return null;
        }

        return $this->constants->lookupProperty($enclosingClass, $fetch->name->toString());
    }

    private function resolveClassName(Node $classNode, ?string $enclosingClass): ?string
    {
        if (!$classNode instanceof Name) {
            return null;
        }
        $name = $classNode->getLast();

        return in_array($name, ['self', 'static'], true) ? $enclosingClass : $name;
    }
}
