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

namespace KonradMichalik\Typo3TranslationValidator\Service;

use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

use function sprintf;

/**
 * ExtensionPathResolver.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
class ExtensionPathResolver
{
    /**
     * @throws ExtensionNotFoundException
     */
    public function resolve(string $extensionKey): string
    {
        if (!ExtensionManagementUtility::isLoaded($extensionKey)) {
            throw new ExtensionNotFoundException(sprintf('Extension "%s" is not installed or not loaded.', $extensionKey), 7613080032);
        }

        return rtrim(ExtensionManagementUtility::extPath($extensionKey), '/');
    }

    public function getLanguageDirectory(string $extensionKey): string
    {
        return $this->resolve($extensionKey).'/Resources/Private/Language';
    }
}
