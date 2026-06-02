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

namespace Test\TranslationTest\Service\Ignored;

use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * SilencedService.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class SilencedService
{
    public function run(): ?string
    {
        return LocalizationUtility::translate('does.not.exist.silenced', 'translation_test');
    }
}
