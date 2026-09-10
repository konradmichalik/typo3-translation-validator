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

use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence};
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;

/**
 * PhpScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScanner extends AbstractScanner implements DynamicCandidateProviderInterface
{
    private const CLASSES_RELATIVE_PATH = 'Classes';

    public function __construct(
        private readonly AstTranslationExtractor $astExtractor,
        private readonly ExtensionConfigLoader $configLoader = new ExtensionConfigLoader(),
        private readonly ClassConstantIndexFactory $constantIndexFactory = new ClassConstantIndexFactory(),
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $helperMethods = $this->configLoader->loadTranslationHelperMethods($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $occurrences = [];
        foreach ($this->findFiles($extensionRoot.'/'.self::CLASSES_RELATIVE_PATH, ['php']) as $file) {
            $content = @file_get_contents($file->getRealPath());
            if (false === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach ($this->astExtractor->extract($content, $file->getRealPath(), $extensionKey, $relativePath, $helperMethods) as $occurrence) {
                $occurrences[] = $occurrence;
            }
            // Labels are frequently referenced as plain `LLL:EXT:` literals or
            // `'LLL:EXT:' . self::EXT_KEY . '/…:key'` concatenations inside config
            // arrays (flash messages, registrations) rather than translate() calls.
            foreach (LllStringExtractor::extractFromPhpResolvingConcats($content, $extensionKey, $constants) as [$key, $line]) {
                $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
            }
        }

        return $this->deduplicate($occurrences);
    }

    public function scanDynamicCandidates(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $candidates = [];
        foreach ($this->readFiles($extensionRoot, self::CLASSES_RELATIVE_PATH, ['php']) as [$content, $relativePath]) {
            foreach (LllStringExtractor::extractDynamicPrefixesFromPhpResolvingConcats($content, $extensionKey, $constants) as [$prefix, $line]) {
                $candidates[] = new DynamicReferenceCandidate($prefix, $relativePath, $line);
            }
        }

        return $candidates;
    }

    /**
     * Drop duplicate occurrences — an ``sL('LLL:EXT:…')`` call is seen by both the
     * translation-call extractor and the loose-literal pass at the same location.
     *
     * @param list<ReferenceOccurrence> $occurrences
     *
     * @return list<ReferenceOccurrence>
     */
    private function deduplicate(array $occurrences): array
    {
        $seen = [];
        $unique = [];
        foreach ($occurrences as $occurrence) {
            $identity = $occurrence->key."\0".$occurrence->file."\0".$occurrence->line;
            if (isset($seen[$identity])) {
                continue;
            }
            $seen[$identity] = true;
            $unique[] = $occurrence;
        }

        return $unique;
    }
}
