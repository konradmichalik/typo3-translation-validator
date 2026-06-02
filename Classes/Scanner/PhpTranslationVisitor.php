<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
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

    public function __construct(
        private readonly ReferenceNormalizer $normalizer,
        private readonly string $extensionKey,
        private readonly string $relativePath,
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
        if (!$node->name instanceof Identifier || 'translate' !== $node->name->toString()) {
            return;
        }
        if (!$node->class instanceof Name) {
            return;
        }

        $className = $node->class->toString();
        if ('LocalizationUtility' !== $className && !str_ends_with($className, '\\LocalizationUtility')) {
            return;
        }

        $key = $this->stringValueAt($node->args, 0);
        if (null === $key) {
            return;
        }

        $extensionName = $this->stringValueAt($node->args, 1);
        $this->occurrences[] = new ReferenceOccurrence(
            $this->normalizer->normalize($key, $extensionName, $this->extensionKey),
            $this->relativePath,
            $node->getStartLine(),
        );
    }

    private function handleMethodCall(MethodCall $node): void
    {
        if (!$node->name instanceof Identifier || 'sL' !== $node->name->toString()) {
            return;
        }

        $key = $this->stringValueAt($node->args, 0);
        if (null === $key || !str_starts_with($key, 'LLL:EXT:')) {
            return;
        }

        $this->occurrences[] = new ReferenceOccurrence($key, $this->relativePath, $node->getStartLine());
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
