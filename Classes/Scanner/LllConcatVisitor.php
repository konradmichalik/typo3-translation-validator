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
use PhpParser\Node\Expr\{Assign, Variable};
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Scalar\String_;
use PhpParser\{Node, NodeVisitorAbstract};

use function array_key_exists;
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

    /** @var list<Concat> */
    private array $concats = [];

    /**
     * @param string|null $extensionKey when set, unresolvable operands sitting in
     *                                  the extension-key slot (directly after the
     *                                  ``LLL:EXT:`` prefix) are substituted with
     *                                  this key — covers the pervasive
     *                                  ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom
     */
    public function __construct(
        private readonly ?string $extensionKey = null,
    ) {}

    public function enterNode(Node $node): null
    {
        if ($node instanceof Assign && $node->var instanceof Variable && is_string($node->var->name)) {
            $this->recordAssignment($node->var->name, $node->expr);

            return null;
        }

        if ($node instanceof String_) {
            // Skip the vast majority of non-LLL literals ('input', 'select',
            // 'passthrough', …) that appear in TCA arrays — collecting them
            // would waste memory and force a second filter pass downstream.
            if (str_starts_with($node->value, 'LLL:EXT:')) {
                $this->directLiterals[] = [$node->value, $node->getStartLine()];
            }

            return null;
        }

        if ($node instanceof Concat) {
            $this->concats[] = $node;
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

        foreach ($this->concats as $concat) {
            $resolved = $this->resolveConcat($concat);
            if (null !== $resolved) {
                yield [$resolved, $concat->getStartLine()];
            }
        }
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

    private function resolveConcat(Concat $concat): ?string
    {
        $result = '';
        foreach ($this->flatten($concat) as $operand) {
            $part = $this->resolveOperand($operand);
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

    private function resolveOperand(Expr $operand): ?string
    {
        if ($operand instanceof String_) {
            return $operand->value;
        }
        if ($operand instanceof Variable && is_string($operand->name)) {
            return $this->varMap[$operand->name] ?? null;
        }

        return null;
    }
}
