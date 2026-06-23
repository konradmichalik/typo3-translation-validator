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

/**
 * TypoScriptScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TypoScriptScanner extends AbstractScanner
{
    private const CONFIGURATION_DIR = 'Configuration';
    private const FILE_EXTENSIONS = ['typoscript', 'tsconfig'];

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        return $this->collectLllLiterals($extensionRoot, [self::CONFIGURATION_DIR], self::FILE_EXTENSIONS);
    }
}
