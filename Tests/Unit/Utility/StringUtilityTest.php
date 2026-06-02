<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Utility;

use KonradMichalik\Typo3TranslationValidator\Utility\StringUtility;
use PHPUnit\Framework\TestCase;

/**
 * StringUtilityTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class StringUtilityTest extends TestCase
{
    public function testEmptyStringReturnsEmptyList(): void
    {
        self::assertSame([], StringUtility::splitCsv(''));
    }

    public function testSingleValueWithoutComma(): void
    {
        self::assertSame(['only'], StringUtility::splitCsv('only'));
    }

    public function testTrimsWhitespaceAroundEntries(): void
    {
        self::assertSame(['a', 'b', 'c'], StringUtility::splitCsv(' a , b ,c '));
    }

    public function testDropsEmptyEntriesFromTrailingCommas(): void
    {
        self::assertSame(['a', 'b'], StringUtility::splitCsv('a,,b,'));
    }

    public function testPreservesFqcnBackslashes(): void
    {
        self::assertSame(
            ['Vendor\Foo', 'Vendor\Bar'],
            StringUtility::splitCsv('Vendor\Foo, Vendor\Bar'),
        );
    }
}
