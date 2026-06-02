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

use KonradMichalik\Typo3TranslationValidator\Detector\OrphanDetector;
use PHPUnit\Framework\TestCase;

/**
 * OrphanDetectorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class OrphanDetectorTest extends TestCase
{
    private OrphanDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new OrphanDetector();
    }

    public function testReturnsEmptyListWhenAllDefinedKeysAreReferenced(): void
    {
        $keys = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b',
        ];

        self::assertSame([], $this->detector->detect($keys, $keys));
    }

    public function testReturnsKeysWithoutMatchingReference(): void
    {
        $defined = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:c',
        ];
        $referenced = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
        ];

        $orphans = $this->detector->detect($defined, $referenced);

        self::assertCount(2, $orphans);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b', $orphans[0]->key);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:c', $orphans[1]->key);
    }

    public function testReportsAllDefinedKeysAsOrphanWhenNothingReferenced(): void
    {
        $defined = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b',
        ];

        $orphans = $this->detector->detect($defined, []);

        self::assertCount(2, $orphans);
    }

    public function testHonoursSuppressionPatterns(): void
    {
        $defined = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.invalid',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title',
        ];

        $orphans = $this->detector->detect($defined, [], ['form.error.*']);

        self::assertCount(1, $orphans);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title', $orphans[0]->key);
    }

    public function testIgnoresExtraReferencesNotPresentInDefinitions(): void
    {
        $defined = ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a'];
        $referenced = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b',
            'LLL:EXT:other/.../locallang.xlf:x',
        ];

        self::assertSame([], $this->detector->detect($defined, $referenced));
    }
}
