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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Result;

use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use PHPUnit\Framework\TestCase;

/**
 * ReferenceOccurrenceTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ReferenceOccurrenceTest extends TestCase
{
    public function testPropertiesAreStoredCorrectly(): void
    {
        $occurrence = new ReferenceOccurrence(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key',
            'Classes/Service/Demo.php',
            42,
        );

        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key', $occurrence->key);
        self::assertSame('Classes/Service/Demo.php', $occurrence->file);
        self::assertSame(42, $occurrence->line);
    }

    public function testLineZeroIsAllowed(): void
    {
        $occurrence = new ReferenceOccurrence('key', 'file.php', 0);

        self::assertSame(0, $occurrence->line);
    }

}
