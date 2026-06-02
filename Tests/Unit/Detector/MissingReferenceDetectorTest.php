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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Detector;

use KonradMichalik\Typo3TranslationValidator\Detector\MissingReferenceDetector;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use PHPUnit\Framework\TestCase;

/**
 * MissingReferenceDetectorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class MissingReferenceDetectorTest extends TestCase
{
    private MissingReferenceDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new MissingReferenceDetector();
    }

    public function testReturnsEmptyListWhenEveryReferenceIsDefined(): void
    {
        $defined = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b',
        ];
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a', 'a.html', 1),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b', 'b.html', 1),
        ];

        self::assertSame([], $this->detector->detect('my_ext', $defined, $occurrences));
    }

    public function testReportsReferencesNotPresentInDefinitionsWithSourceLocations(): void
    {
        $defined = ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:exists'];
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:exists', 'a.html', 1),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', 'Templates/Demo.html', 5),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:also.missing', 'Classes/Service/Demo.php', 12),
        ];

        $missing = $this->detector->detect('my_ext', $defined, $occurrences);

        self::assertCount(2, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', $missing[0]->key);
        self::assertCount(1, $missing[0]->occurrences);
        self::assertSame('Templates/Demo.html', $missing[0]->occurrences[0]->file);
        self::assertSame(5, $missing[0]->occurrences[0]->line);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:also.missing', $missing[1]->key);
        self::assertSame('Classes/Service/Demo.php', $missing[1]->occurrences[0]->file);
        self::assertSame(12, $missing[1]->occurrences[0]->line);
    }

    public function testFiltersOutCrossExtensionReferences(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:other_ext/Resources/Private/Language/locallang.xlf:x', 'a.html', 1),
            new ReferenceOccurrence('LLL:EXT:typo3/cms-backend/Resources/Private/Language/locallang.xlf:y', 'b.html', 2),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:local.typo', 'c.html', 3),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences);

        self::assertCount(1, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:local.typo', $missing[0]->key);
    }

    public function testHonoursSuppressionPatterns(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required', 'Demo.html', 4),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', 'Demo.html', 9),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences, ['form.error.*']);

        // form.error.required swallowed — only typo remains
        self::assertCount(1, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', $missing[0]->key);
    }

    public function testGroupsMultipleOccurrencesUnderSameKey(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dup', 'one.html', 3),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dup', 'two.html', 8),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dup', 'three.php', 42),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences);

        self::assertCount(1, $missing);
        self::assertCount(3, $missing[0]->occurrences);
        self::assertSame(['one.html', 'two.html', 'three.php'], array_map(static fn (ReferenceOccurrence $o) => $o->file, $missing[0]->occurrences));
    }
}
