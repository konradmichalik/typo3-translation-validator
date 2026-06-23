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

use KonradMichalik\Typo3TranslationValidator\Detector\BaselineFilter;
use KonradMichalik\Typo3TranslationValidator\Result\{Baseline, MissingReferenceResult, OrphanReport, OrphanResult, ReferenceOccurrence};
use PHPUnit\Framework\TestCase;

/**
 * BaselineFilterTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class BaselineFilterTest extends TestCase
{
    private BaselineFilter $filter;

    protected function setUp(): void
    {
        $this->filter = new BaselineFilter();
    }

    public function testRemovesBaselinedOrphanButKeepsNewOne(): void
    {
        $report = $this->report(
            orphans: [
                'LLL:EXT:my_ext/.../locallang.xlf:legacy',
                'LLL:EXT:my_ext/.../locallang.xlf:fresh',
            ],
            missing: [],
        );
        $baseline = new Baseline(['LLL:EXT:my_ext/.../locallang.xlf:legacy'], []);

        $result = $this->filter->apply($report, $baseline);

        self::assertCount(1, $result->report->orphans);
        self::assertSame('LLL:EXT:my_ext/.../locallang.xlf:fresh', $result->report->orphans[0]->key);
    }

    public function testKeepsImmutableReportMetadata(): void
    {
        $report = $this->report(orphans: ['LLL:EXT:my_ext/.../locallang.xlf:legacy'], missing: []);
        $baseline = new Baseline(['LLL:EXT:my_ext/.../locallang.xlf:legacy'], []);

        $result = $this->filter->apply($report, $baseline);

        self::assertNotSame($report, $result->report);
        self::assertSame('my_ext', $result->report->extensionKey);
        self::assertSame(10, $result->report->totalDefined);
    }

    public function testFiltersMissingReferenceOccurrencesPerFile(): void
    {
        $report = $this->report(
            orphans: [],
            missing: [
                ['LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Baselined.php', 5],
                ['LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Fresh.php', 9],
            ],
        );
        $baseline = new Baseline([], [
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Baselined.php'],
        ]);

        $result = $this->filter->apply($report, $baseline);

        self::assertCount(1, $result->report->missingReferences);
        $occurrences = $result->report->missingReferences[0]->occurrences;
        self::assertCount(1, $occurrences);
        self::assertSame('Classes/Fresh.php', $occurrences[0]->file);
    }

    public function testDropsMissingReferenceEntirelyWhenAllOccurrencesBaselined(): void
    {
        $report = $this->report(
            orphans: [],
            missing: [['LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Foo.php', 5]],
        );
        $baseline = new Baseline([], [
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Foo.php'],
        ]);

        $result = $this->filter->apply($report, $baseline);

        self::assertSame([], $result->report->missingReferences);
    }

    public function testReportsStaleBaselineEntriesNoLongerFound(): void
    {
        $report = $this->report(orphans: ['LLL:EXT:my_ext/.../locallang.xlf:still'], missing: []);
        $baseline = new Baseline([
            'LLL:EXT:my_ext/.../locallang.xlf:still',
            'LLL:EXT:my_ext/.../locallang.xlf:gone',
        ], [
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Removed.php'],
        ]);

        $result = $this->filter->apply($report, $baseline);

        self::assertSame(['LLL:EXT:my_ext/.../locallang.xlf:gone'], $result->staleOrphanKeys);
        self::assertSame([
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Removed.php'],
        ], $result->staleMissingReferences);
        self::assertSame(2, $result->staleCount());
    }

    public function testEmptyBaselinePassesEverythingThroughWithoutStale(): void
    {
        $report = $this->report(orphans: ['LLL:EXT:my_ext/.../locallang.xlf:a'], missing: []);

        $result = $this->filter->apply($report, new Baseline());

        self::assertCount(1, $result->report->orphans);
        self::assertSame(0, $result->staleCount());
    }

    /**
     * @param list<string>                         $orphans
     * @param list<array{0:string,1:string,2:int}> $missing [key, file, line]
     */
    private function report(array $orphans, array $missing): OrphanReport
    {
        $byKey = [];
        foreach ($missing as [$key, $file, $line]) {
            $byKey[$key][] = new ReferenceOccurrence($key, $file, $line);
        }

        $missingResults = [];
        foreach ($byKey as $key => $occurrences) {
            $missingResults[] = new MissingReferenceResult($key, $occurrences);
        }

        return new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 10,
            totalReferenced: 5,
            orphans: array_map(static fn (string $k): OrphanResult => new OrphanResult($k), $orphans),
            missingReferences: $missingResults,
        );
    }
}
