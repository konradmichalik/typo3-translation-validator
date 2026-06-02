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
use PhpParser\Node\{Arg, Identifier, Name};
use PhpParser\Node\Expr\{MethodCall, StaticCall};
use PhpParser\Node\Scalar\String_;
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

    private function handleStaticCall(StaticCall $node): void
    {
        if (!$node->name instanceof Identifier || !$node->class instanceof Name) {
            return;
        }
        $methodName = $node->name->toString();

        if ('translate' === $methodName && $this->isLocalizationUtility($node->class->toString())) {
            $key = $this->stringValueAt($node->args, 0);
            if (null === $key) {
                return;
            }
            $this->emitNormalized($node, $key, $this->stringValueAt($node->args, 1));

            return;
        }

        if (in_array($methodName, $this->helperMethods, true)) {
            $key = $this->stringValueAt($node->args, 0);
            if (null !== $key) {
                $this->emitNormalized($node, $key, null);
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
            }
        }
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
