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
use KonradMichalik\Typo3TranslationValidator\Utility\SourceFile;

/**
 * TcaScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TcaScanner extends AbstractScanner implements DynamicCandidateProviderInterface
{
    private const TCA_RELATIVE_PATH = 'Configuration/TCA';

    public function __construct(
        private readonly ClassConstantIndexFactory $constantIndexFactory = new ClassConstantIndexFactory(),
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $occurrences = [];
        foreach ($this->findFiles($extensionRoot.'/'.self::TCA_RELATIVE_PATH, ['php']) as $file) {
            $content = SourceFile::read($file->getRealPath());
            if (null === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach (LllStringExtractor::extractFromPhpResolvingConcats($content, $extensionKey, $constants) as [$key, $line]) {
                $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
            }
        }

        return $occurrences;
    }

    public function scanDynamicCandidates(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $candidates = [];
        foreach ($this->readFiles($extensionRoot, self::TCA_RELATIVE_PATH, ['php']) as [$content, $relativePath]) {
            foreach (LllStringExtractor::extractDynamicPrefixesFromPhpResolvingConcats($content, $extensionKey, $constants) as [$prefix, $line]) {
                $candidates[] = new DynamicReferenceCandidate($prefix, $relativePath, $line);
            }
        }

        return $candidates;
    }
}
