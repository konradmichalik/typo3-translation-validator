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

    public function testPascalToSnakeConvertsPascalCase(): void
    {
        self::assertSame('my_ext', StringUtility::pascalToSnake('MyExt'));
        self::assertSame('indexed_search', StringUtility::pascalToSnake('IndexedSearch'));
        self::assertSame('rte_ckeditor', StringUtility::pascalToSnake('RteCkeditor'));
    }

    public function testPascalToSnakeConvertsCamelCase(): void
    {
        self::assertSame('my_ext', StringUtility::pascalToSnake('myExt'));
    }

    public function testPascalToSnakeLeavesSnakeCaseUntouched(): void
    {
        self::assertSame('my_ext', StringUtility::pascalToSnake('my_ext'));
        self::assertSame('felogin', StringUtility::pascalToSnake('felogin'));
    }

    public function testLineFromByteOffsetReturnsLineNumber(): void
    {
        $content = "first\nsecond\nthird";
        self::assertSame(1, StringUtility::lineFromByteOffset($content, 0));
        self::assertSame(1, StringUtility::lineFromByteOffset($content, 4));
        self::assertSame(2, StringUtility::lineFromByteOffset($content, 6));   // start of "second"
        self::assertSame(3, StringUtility::lineFromByteOffset($content, 13));  // start of "third"
    }

    public function testLineFromByteOffsetReturnsOneForNonPositiveOffset(): void
    {
        self::assertSame(1, StringUtility::lineFromByteOffset("a\nb", 0));
        self::assertSame(1, StringUtility::lineFromByteOffset("a\nb", -1));
    }
}
