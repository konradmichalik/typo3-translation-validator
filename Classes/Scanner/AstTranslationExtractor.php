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
use PhpParser\{Error, NodeTraverser, Parser, ParserFactory};
use PhpParser\Node\Stmt;
use Psr\Log\{LoggerInterface, NullLogger};

use function sprintf;

/**
 * AstTranslationExtractor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class AstTranslationExtractor
{
    private Parser $parser;

    public function __construct(
        private ReferenceNormalizer $normalizer,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    /**
     * @param list<string> $helperMethods method names recognised as translation helpers
     *
     * @return list<ReferenceOccurrence>
     */
    public function extract(string $content, string $filePath, string $extensionKey, string $relativePath, array $helperMethods): array
    {
        $ast = $this->parse($content, $filePath);
        if (null === $ast) {
            return [];
        }

        $visitor = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath, $helperMethods);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        return $visitor->getOccurrences();
    }

    /**
     * Like {@see extract()} but additionally collects the loose ``LLL:EXT:``
     * literals and concatenations that {@see LllConcatVisitor} resolves.
     *
     * Parsing dominates the scan (php-parser accounts for ~90% of it), so both
     * visitors run against a single AST instead of the file being parsed twice.
     * Neither visitor mutates nodes, which makes stacking them on one traverser
     * equivalent to two separate traversals.
     *
     * @param list<string> $helperMethods method names recognised as translation helpers
     *
     * @return list<ReferenceOccurrence>
     */
    public function extractIncludingLllLiterals(
        string $content,
        string $filePath,
        string $extensionKey,
        string $relativePath,
        array $helperMethods,
        ?ClassConstantIndex $constants = null,
    ): array {
        $ast = $this->parse($content, $filePath);
        if (null === $ast) {
            return [];
        }

        $translations = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath, $helperMethods);
        $literals = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($translations);
        $traverser->addVisitor($literals);
        $traverser->traverse($ast);

        $occurrences = $translations->getOccurrences();
        foreach (LllStringExtractor::filterLllCandidates($literals->getCandidates()) as [$key, $line]) {
            $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
        }

        return $occurrences;
    }

    /**
     * Key prefixes of translation calls and `LLL:EXT:` chains that a runtime
     * value completes, as `[prefix, line]`. One parse, both visitors; an
     * unparsable file is not logged again, {@see extractIncludingLllLiterals()}
     * already did.
     *
     * @param list<string> $helperMethods method names recognised as translation helpers
     *
     * @return list<array{0: string, 1: int}>
     */
    public function extractDynamicPrefixes(
        string $content,
        string $extensionKey,
        string $relativePath,
        array $helperMethods,
        ?ClassConstantIndex $constants = null,
    ): array {
        $ast = $this->parse($content, null);
        if (null === $ast) {
            return [];
        }

        $translations = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath, $helperMethods);
        $literals = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($translations);
        $traverser->addVisitor($literals);
        $traverser->traverse($ast);

        return [...$translations->getDynamicPrefixes(), ...iterator_to_array(LllStringExtractor::dynamicPrefixesOf($literals), false)];
    }

    /**
     * @return array<Stmt>|null null when the file does not parse (logged when a path is given)
     */
    private function parse(string $content, ?string $filePath): ?array
    {
        try {
            return $this->parser->parse($content);
        } catch (Error $error) {
            if (null === $filePath) {
                return null;
            }
            $this->logger->notice(sprintf('Skipping unparsable PHP file %s: %s', $filePath, $error->getMessage()));

            return null;
        }
    }
}
