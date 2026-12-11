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

use KonradMichalik\Typo3TranslationValidator\Resolver\ReferenceNormalizer;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use PhpParser\Node\{Arg, Identifier, InterpolatedStringPart, Name};
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\{MethodCall, StaticCall};
use PhpParser\Node\Scalar\{InterpolatedString, String_};
use PhpParser\{Node, NodeVisitorAbstract};

use function in_array;

/**
 * PhpTranslationVisitor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpTranslationVisitor extends NodeVisitorAbstract
{
    /** @var list<ReferenceOccurrence> */
    private array $occurrences = [];

    /** @var list<array{0: string, 1: int}> */
    private array $dynamicPrefixes = [];

    /**
     * @param list<string> $helperMethods method names that resolve their first
     *                                    string argument against the current
     *                                    extension's default `locallang.xlf`
     */
    public function __construct(
        private readonly ReferenceNormalizer $normalizer,
        private readonly string $extensionKey,
        private readonly string $relativePath,
        private readonly array $helperMethods = [],
    ) {}

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof StaticCall) {
            $this->handleStaticCall($node);
        }
        if ($node instanceof MethodCall) {
            $this->handleMethodCall($node);
        }

        return null;
    }

    /**
     * @return list<ReferenceOccurrence>
     */
    public function getOccurrences(): array
    {
        return $this->occurrences;
    }

    /**
     * Key prefixes of translation calls whose key is assembled at runtime, as
     * `[prefix, line]`.
     *
     * @return list<array{0: string, 1: int}>
     */
    public function getDynamicPrefixes(): array
    {
        return $this->dynamicPrefixes;
    }

    private function handleStaticCall(StaticCall $node): void
    {
        if (!$node->name instanceof Identifier || !$node->class instanceof Name) {
            return;
        }
        $methodName = $node->name->toString();

        if ('translate' === $methodName && $this->isLocalizationUtility($node->class->toString())) {
            $key = $this->stringValueAt($node->args, 0);
            if (null === $key) {
                $this->recordDynamicPrefix($node);

                return;
            }
            $this->emitNormalized($node, $key, $this->stringValueAt($node->args, 1));

            return;
        }

        if (in_array($methodName, $this->helperMethods, true)) {
            $key = $this->stringValueAt($node->args, 0);
            if (null !== $key) {
                $this->emitNormalized($node, $key, null);
            } else {
                $this->recordDynamicPrefix($node);
            }
        }
    }

    private function handleMethodCall(MethodCall $node): void
    {
        if (!$node->name instanceof Identifier) {
            return;
        }
        $methodName = $node->name->toString();

        if ('sL' === $methodName) {
            $key = $this->stringValueAt($node->args, 0);
            if (null === $key || !str_starts_with($key, 'LLL:EXT:')) {
                return;
            }
            $this->occurrences[] = new ReferenceOccurrence($key, $this->relativePath, $node->getStartLine());

            return;
        }

        if (in_array($methodName, $this->helperMethods, true)) {
            $key = $this->stringValueAt($node->args, 0);
            if (null !== $key) {
                $this->emitNormalized($node, $key, null);
            } else {
                $this->recordDynamicPrefix($node);
            }
        }
    }

    /**
     * A key argument that starts with a literal and continues with a runtime
     * value (`'validation.' . $type`, `"validation.$type"`). `LLL:` strings are
     * left to {@see LllConcatVisitor}.
     */
    private function recordDynamicPrefix(StaticCall|MethodCall $node): void
    {
        $arg = $node->args[0] ?? null;
        if (!$arg instanceof Arg) {
            return;
        }

        $literal = $this->leadingLiteral($arg->value);
        if (null !== $literal && '' !== $literal && !str_starts_with($literal, 'LLL:')) {
            $this->dynamicPrefixes[] = [$literal, $node->getStartLine()];
        }
    }

    private function leadingLiteral(Expr $expr): ?string
    {
        $dynamic = false;
        while ($expr instanceof Concat) {
            $dynamic = $dynamic || !$expr->right instanceof String_;
            $expr = $expr->left;
        }

        if ($expr instanceof String_) {
            return $dynamic ? $expr->value : null;
        }
        if ($expr instanceof InterpolatedString && ($expr->parts[0] ?? null) instanceof InterpolatedStringPart) {
            return $expr->parts[0]->value;
        }

        return null;
    }

    private function isLocalizationUtility(string $className): bool
    {
        return 'LocalizationUtility' === $className || str_ends_with($className, '\\LocalizationUtility');
    }

    private function emitNormalized(StaticCall|MethodCall $node, string $key, ?string $extensionName): void
    {
        $this->occurrences[] = new ReferenceOccurrence(
            $this->normalizer->normalize($key, $extensionName, $this->extensionKey),
            $this->relativePath,
            $node->getStartLine(),
        );
    }

    /**
     * @param array<int, Arg|Node\VariadicPlaceholder> $args
     */
    private function stringValueAt(array $args, int $index): ?string
    {
        $arg = $args[$index] ?? null;
        if (!$arg instanceof Arg || !$arg->value instanceof String_) {
            return null;
        }

        return $arg->value->value;
    }
}
