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

namespace Test\TranslationTest\Service;

use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * MissingService.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class MissingService
{
    public function typoInShortFormCall(): ?string
    {
        // "greeting_renamed" no longer exists — typical "key was renamed" case.
        return LocalizationUtility::translate('greeting_renamed', 'translation_test');
    }

    public function typoInFullLllForm(): ?string
    {
        // Direct LLL with a typo: "greetng" instead of "greeting".
        return LocalizationUtility::translate(
            'LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:referenced.php.greetng',
        );
    }

    public function backendStyleSlCall(): string
    {
        // Backend-style LanguageService->sL referencing a key that never existed.
        return $GLOBALS['LANG']->sL(
            'LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:php.does_not_exist',
        );
    }
}
