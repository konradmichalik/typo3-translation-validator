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

use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;

/**
 * PhpScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScanner extends AbstractScanner
{
    private const CLASSES_RELATIVE_PATH = 'Classes';

    public function __construct(
        private readonly AstTranslationExtractor $astExtractor,
        private readonly ExtensionConfigLoader $configLoader = new ExtensionConfigLoader(),
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $helperMethods = $this->configLoader->loadTranslationHelperMethods($extensionPath);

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
        }

        return $occurrences;
    }
}
