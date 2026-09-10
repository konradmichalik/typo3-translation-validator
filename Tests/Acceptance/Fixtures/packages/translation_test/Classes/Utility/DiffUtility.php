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

namespace Test\TranslationTest\Utility;

/**
 * DiffUtility.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DiffUtility
{
    public function label(string $actiontype): string
    {
        $ll = 'LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:orphan.history.record.';

        return $ll.$actiontype;
    }
}
