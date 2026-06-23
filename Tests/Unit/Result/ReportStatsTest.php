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

use KonradMichalik\Typo3TranslationValidator\Result\ReportStats;
use PHPUnit\Framework\TestCase;

/**
 * ReportStatsTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ReportStatsTest extends TestCase
{
    public function testPropertiesAreStoredCorrectly(): void
    {
        $stats = new ReportStats(durationMs: 142, xliffFileCount: 4, referenceSourceFileCount: 18);

        self::assertSame(142, $stats->durationMs);
        self::assertSame(4, $stats->xliffFileCount);
        self::assertSame(18, $stats->referenceSourceFileCount);
    }

    public function testZeroValuesAreAllowed(): void
    {
        $stats = new ReportStats(durationMs: 0, xliffFileCount: 0, referenceSourceFileCount: 0);

        self::assertSame(0, $stats->durationMs);
        self::assertSame(0, $stats->xliffFileCount);
        self::assertSame(0, $stats->referenceSourceFileCount);
    }

}
