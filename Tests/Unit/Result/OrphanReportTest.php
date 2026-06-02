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

use KonradMichalik\Typo3TranslationValidator\Result\{MissingReferenceResult, OrphanReport, OrphanResult, ReferenceOccurrence};
use PHPUnit\Framework\TestCase;

/**
 * OrphanReportTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class OrphanReportTest extends TestCase
{
    public function testHasOrphansReturnsFalseForEmptyList(): void
    {
        $report = new OrphanReport('my_ext', 10, 10, []);

        self::assertFalse($report->hasOrphans());
    }

    public function testHasOrphansReturnsTrueWhenOrphansExist(): void
    {
        $report = new OrphanReport('my_ext', 10, 8, [
            new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:unused.key'),
        ]);

        self::assertTrue($report->hasOrphans());
    }

    public function testHasMissingReferencesDefaultsToFalse(): void
    {
        $report = new OrphanReport('my_ext', 10, 10, []);

        self::assertFalse($report->hasMissingReferences());
    }

    public function testHasMissingReferencesReturnsTrueWhenPresent(): void
    {
        $report = new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 10,
            totalReferenced: 11,
            orphans: [],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', 'demo.html', 1)],
                ),
            ],
        );

        self::assertTrue($report->hasMissingReferences());
    }
}
