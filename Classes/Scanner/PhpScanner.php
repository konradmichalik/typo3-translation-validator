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
use PhpParser\{Error, NodeTraverser, Parser, ParserFactory};
use Psr\Log\{LoggerInterface, NullLogger};

use function sprintf;

/**
 * PhpScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScanner extends AbstractScanner
{
    private const CLASSES_RELATIVE_PATH = 'Classes';

    private readonly Parser $parser;

    public function __construct(
        private readonly ReferenceNormalizer $normalizer,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = [];
        foreach ($this->findFiles($extensionRoot.'/'.self::CLASSES_RELATIVE_PATH, ['php']) as $file) {
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach ($this->extractOccurrences($file->getRealPath(), $extensionKey, $relativePath) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * @return iterable<ReferenceOccurrence>
     */
    private function extractOccurrences(string $filePath, string $extensionKey, string $relativePath): iterable
    {
        $content = @file_get_contents($filePath);
        if (false === $content) {
            return;
        }

        try {
            $ast = $this->parser->parse($content);
        } catch (Error $error) {
            $this->logger->notice(sprintf('Skipping unparsable PHP file %s: %s', $filePath, $error->getMessage()));

            return;
        }

        if (null === $ast) {
            return;
        }

        $visitor = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        yield from $visitor->getOccurrences();
    }
}
