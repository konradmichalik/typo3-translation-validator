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

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\{Assign, ClassConstFetch, StaticPropertyFetch, Variable};
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\{Identifier, Name, VarLikeIdentifier};
use PhpParser\Node\Scalar\String_;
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

    /** @var list<array{0: string, 1: int}> */
    private array $directLiterals = [];

    /** @var list<array{0: Concat, 1: string|null}> concat paired with its enclosing class short name */
    private array $concats = [];

    /** @var list<string> short names of the classes currently being traversed */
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
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof ClassLike && $node->name instanceof Identifier) {
            array_pop($this->classStack);
        }

        return null;
    }

    /**
     * @return iterable<array{0: string, 1: int}>
     */
    public function getCandidates(): iterable
    {
        foreach ($this->directLiterals as $entry) {
            yield $entry;
        }

        foreach ($this->concats as [$concat, $enclosingClass]) {
            $resolved = $this->resolveConcat($concat, $enclosingClass);
            if (null !== $resolved) {
                yield [$resolved, $concat->getStartLine()];
            }
        }
    }

    private function enterClassLike(ClassLike $node): void
    {
        if ($node->name instanceof Identifier) {
            $this->classStack[] = $node->name->toString();
        }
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
        if (str_starts_with($node->value, 'LLL:EXT:')) {
            $this->directLiterals[] = [$node->value, $node->getStartLine()];
        }
    }

    private function recordConcat(Concat $node): void
    {
        $count = count($this->classStack);
        $this->concats[] = [$node, $count > 0 ? $this->classStack[$count - 1] : null];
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
    }

    private function resolveConcat(Concat $concat, ?string $enclosingClass): ?string
    {
        $result = '';
        foreach ($this->flatten($concat) as $operand) {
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

            return null;
        }

        return str_starts_with($result, self::LLL_PREFIX) ? $result : null;
    }

    /**
     * Flatten a (left-associative) concat tree into its operands, in source order.
     *
     * @return list<Expr>
     */
    private function flatten(Concat $concat): array
    {
        $operands = [];
        foreach ([$concat->left, $concat->right] as $side) {
            if ($side instanceof Concat) {
                foreach ($this->flatten($side) as $nested) {
                    $operands[] = $nested;
                }
                continue;
            }
            $operands[] = $side;
        }

        return $operands;
    }

    private function resolveOperand(Expr $operand, ?string $enclosingClass): ?string
    {
        if ($operand instanceof String_) {
            return $operand->value;
        }
        if ($operand instanceof Variable && is_string($operand->name)) {
            return $this->varMap[$operand->name] ?? null;
        }
        if ($operand instanceof ClassConstFetch) {
            return $this->resolveClassConstant($operand);
        }
        if ($operand instanceof StaticPropertyFetch) {
            return $this->resolveStaticProperty($operand, $enclosingClass);
        }

        return null;
    }

    private function resolveClassConstant(ClassConstFetch $fetch): ?string
    {
        if (null === $this->constants || !$fetch->class instanceof Name || !$fetch->name instanceof Identifier) {
            return null;
        }

        return $this->constants->lookup($fetch->class->getLast(), $fetch->name->toString());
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

        return $this->constants->lookupStaticProperty($class, $fetch->name->toString());
    }

    private function resolveClassName(Node $classNode, ?string $enclosingClass): ?string
    {
        if (!$classNode instanceof Name) {
            return null;
        }
        $name = $classNode->getLast();

        return in_array($name, ['self', 'static', 'parent'], true) ? $enclosingClass : $name;
    }
}
