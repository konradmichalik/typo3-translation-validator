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
 * ScannerInterface.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
interface ScannerInterface
{
    /**
     * Scan an extension for translation references.
     *
     * @param string $extensionKey  the key of the extension currently being scanned (for implicit-mode resolution)
     * @param string $extensionPath absolute filesystem path to the extension root
     *
     * @return list<ReferenceOccurrence> fully-qualified references with their source location
     */
    public function scan(string $extensionKey, string $extensionPath): array;
}
