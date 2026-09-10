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
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testSplitsAnXliffTwoReference(): void
    {
        // `.xliff` is a valid source extension (DefinedKeyCollector collects it),
        // so the split has to understand it as well as `.xlf`.
        self::assertSame(
            ['Resources/Private/Language/locallang.xliff', 'welcome.title'],
            LllPath::split('LLL:EXT:my_ext/Resources/Private/Language/locallang.xliff:welcome.title'),
        );
    }

    /**
     * @param non-empty-string $filename
     */
    #[DataProvider('languageVariantFilenames')]
    public function testClassifiesLanguageVariantFilenames(string $filename, bool $expected): void
    {
        self::assertSame($expected, LllPath::isLanguageVariantFilename($filename));
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function languageVariantFilenames(): iterable
    {
        yield 'source file' => ['locallang.xlf', false];
        yield 'prefixed source file' => ['locallang_db.xlf', false];
        yield 'two-letter translation' => ['de.locallang.xlf', true];
        yield 'three-letter translation' => ['eng.locallang.xlf', true];
        yield 'region-tagged translation' => ['de-CH.locallang.xlf', true];
        yield 'lowercase region translation' => ['pt-br.locallang_db.xlf', true];
        yield 'script-tagged translation' => ['zh-Hant.locallang.xlf', true];
        yield 'underscore-normalised translation' => ['de_CH.locallang.xlf', true];
        yield 'xliff extension translation' => ['de.locallang.xliff', true];
        // Short *source* filenames are what the trailing `.+\.xli?f` guards:
        // under the `direct` domain naming scheme `ext.db` resolves to db.xlf,
        // which is a source file and not a German translation.
        yield 'two-letter source file' => ['db.xlf', false];
        yield 'be source file' => ['be.xlf', false];
        yield 'three-letter source file' => ['mod.xlf', false];
        yield 'js source file' => ['js.xlf', false];
        yield 'messages source file' => ['messages.xlf', false];
    }
}
