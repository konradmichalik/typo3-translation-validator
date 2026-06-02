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
        try {
            $ast = $this->parser->parse($content);
        } catch (Error $error) {
            $this->logger->notice(sprintf('Skipping unparsable PHP file %s: %s', $filePath, $error->getMessage()));

            return [];
        }

        if (null === $ast) {
            return [];
        }

        $visitor = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath, $helperMethods);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        return $visitor->getOccurrences();
    }
}
