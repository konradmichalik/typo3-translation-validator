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

use KonradMichalik\Typo3TranslationValidator\Result\{BaselineFilterResult, OrphanReport};
use PHPUnit\Framework\TestCase;

/**
 * BaselineFilterResultTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class BaselineFilterResultTest extends TestCase
{
    private function makeReport(): OrphanReport
    {
        return new OrphanReport('my_ext', 10, 10, []);
    }

    public function testStaleCountIsZeroWhenNoStaleEntries(): void
    {
        $result = new BaselineFilterResult($this->makeReport(), [], []);

        self::assertSame(0, $result->staleCount());
    }

    public function testStaleCountSumsOrphanKeysAndMissingReferences(): void
    {
        $result = new BaselineFilterResult(
            $this->makeReport(),
            ['key1', 'key2'],
            [
                ['key' => 'missing1', 'file' => 'locallang.xlf'],
                ['key' => 'missing2', 'file' => 'locallang.xlf'],
                ['key' => 'missing3', 'file' => 'locallang.xlf'],
            ],
        );

        self::assertSame(5, $result->staleCount());
    }

    public function testStaleCountCountsOnlyOrphanKeys(): void
    {
        $result = new BaselineFilterResult($this->makeReport(), ['a', 'b', 'c'], []);

        self::assertSame(3, $result->staleCount());
    }

    public function testStaleCountCountsOnlyMissingReferences(): void
    {
        $result = new BaselineFilterResult(
            $this->makeReport(),
            [],
            [['key' => 'x', 'file' => 'locallang.xlf']],
        );

        self::assertSame(1, $result->staleCount());
    }

    public function testReportIsStoredCorrectly(): void
    {
        $report = $this->makeReport();
        $result = new BaselineFilterResult($report, [], []);

        self::assertSame($report, $result->report);
    }

    public function testStaleOrphanKeysAreStoredCorrectly(): void
    {
        $keys = ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:stale'];
        $result = new BaselineFilterResult($this->makeReport(), $keys, []);

        self::assertSame($keys, $result->staleOrphanKeys);
    }

    public function testStaleMissingReferencesAreStoredCorrectly(): void
    {
        $refs = [['key' => 'stale.key', 'file' => 'locallang.xlf']];
        $result = new BaselineFilterResult($this->makeReport(), [], $refs);

        self::assertSame($refs, $result->staleMissingReferences);
    }
}
