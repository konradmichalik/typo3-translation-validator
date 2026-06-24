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

use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;

/**
 * TcaScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TcaScanner extends AbstractScanner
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
            $content = @file_get_contents($file->getRealPath());
            if (false === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach (LllStringExtractor::extractFromPhpResolvingConcats($content, $extensionKey, $constants) as [$key, $line]) {
                $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
            }
        }

        return $occurrences;
    }
}
