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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Detector;

use KonradMichalik\Typo3TranslationValidator\Detector\SuppressionMatcher;
use PHPUnit\Framework\TestCase;

/**
 * SuppressionMatcherTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class SuppressionMatcherTest extends TestCase
{
    private SuppressionMatcher $matcher;

    protected function setUp(): void
    {
        $this->matcher = new SuppressionMatcher();
    }

    public function testReturnsFalseWhenNoPatternsAreGiven(): void
    {
        self::assertFalse($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo',
            [],
        ));
    }

    public function testMatchesAgainstShortKey(): void
    {
        self::assertTrue($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required',
            ['form.error.*'],
        ));
    }

    public function testMatchesAgainstFullLllPath(): void
    {
        self::assertTrue($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_dynamic.xlf:foo',
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_dynamic.xlf:*'],
        ));
    }

    public function testDoesNotMatchWhenPatternIsTooSpecific(): void
    {
        self::assertFalse($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.required',
            ['form.error.*'],
        ));
    }

    public function testQuestionMarkMatchesSingleCharacter(): void
    {
        self::assertTrue($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:err.a',
            ['err.?'],
        ));
        self::assertFalse($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:err.ab',
            ['err.?'],
        ));
    }

    public function testAnchorsPatternsFullyByDefault(): void
    {
        // "form" alone must NOT match "form.error.required" — patterns are anchored
        self::assertFalse($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required',
            ['form'],
        ));
    }

    public function testHonoursAnyOfMultiplePatterns(): void
    {
        self::assertTrue($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:plugin.tx_myext.foo',
            ['form.*', 'plugin.tx_myext.*'],
        ));
    }

    public function testIgnoresEmptyPatternsInList(): void
    {
        self::assertTrue($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:keep.me',
            ['', 'keep.*', ''],
        ));
    }

    public function testRegexMetacharactersAreEscaped(): void
    {
        // Pattern contains a literal "." that should not act as a regex wildcard
        self::assertTrue($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo.bar',
            ['foo.bar'],
        ));
        // The "." in the pattern is escaped, so "fooXbar" must NOT match
        self::assertFalse($this->matcher->matches(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:fooXbar',
            ['foo.bar'],
        ));
    }
}
