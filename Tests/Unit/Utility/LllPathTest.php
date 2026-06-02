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

use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;
use PHPUnit\Framework\TestCase;

/**
 * LllPathTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllPathTest extends TestCase
{
    public function testSplitsXlfReferenceIntoFileAndKey(): void
    {
        self::assertSame(
            ['Resources/Private/Language/locallang.xlf', 'welcome.title'],
            LllPath::split('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title'),
        );
    }

    public function testSplitsDottedKeyAcrossMultipleColons(): void
    {
        self::assertSame(
            ['Resources/Private/Language/locallang.xlf', 'a.b.c'],
            LllPath::split('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a.b.c'),
        );
    }

    public function testReturnsEmptyFileForMalformedReference(): void
    {
        self::assertSame(['', 'not-a-reference'], LllPath::split('not-a-reference'));
    }

    public function testShortKeyReturnsKeyForValidReference(): void
    {
        self::assertSame(
            'welcome.title',
            LllPath::shortKey('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title'),
        );
    }

    public function testShortKeyReturnsNullForMalformedReference(): void
    {
        self::assertNull(LllPath::shortKey('not-a-reference'));
    }
}
