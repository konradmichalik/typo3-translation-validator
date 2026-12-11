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
use KonradMichalik\Typo3TranslationValidator\Utility\SourceFile;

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
    private const EXTENSION_CONFIGURATION_TEMPLATE = 'ext_conf_template.txt';

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = $this->collectLllLiterals($extensionRoot, [self::CONFIGURATION_DIR], self::FILE_EXTENSIONS);

        // Extension-configuration labels (`label=LLL:EXT:…`) sit in this TypoScript-syntax file
        $template = $extensionRoot.'/'.self::EXTENSION_CONFIGURATION_TEMPLATE;
        $content = is_file($template) ? SourceFile::read($template) : null;
        if (null !== $content) {
            foreach (LllStringExtractor::extractReferences($content) as [$key, $line]) {
                $occurrences[] = new ReferenceOccurrence($key, self::EXTENSION_CONFIGURATION_TEMPLATE, $line);
            }
        }

        return $occurrences;
    }
}
