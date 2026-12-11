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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Renderer;

use KonradMichalik\Typo3TranslationValidator\Renderer\JsonReportRenderer;
use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, MissingReferenceResult, OrphanReport, OrphanResult, ReferenceOccurrence, ReportStats};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * JsonReportRendererTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class JsonReportRendererTest extends TestCase
{
    public function testEmitsEmptyExtensionsListWhenNoReportRendered(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->finish();

        self::assertSame(
            ['extensions' => []],
            json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function testEmitsOrphansWithoutMissingByDefault(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 5,
            totalReferenced: 3,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:unused'),
            ],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [new ReferenceOccurrence('LLL:EXT:my_ext/.../locallang.xlf:typo', 'Demo.html', 12)],
                ),
            ],
        ));

        $renderer->finish();

        $payload = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertCount(1, $payload['extensions']);
        self::assertSame('my_ext', $payload['extensions'][0]['extension']);
        self::assertSame(5, $payload['extensions'][0]['totalDefined']);
        self::assertSame(3, $payload['extensions'][0]['totalReferenced']);
        self::assertCount(1, $payload['extensions'][0]['orphans']);
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:unused',
            $payload['extensions'][0]['orphans'][0]['key'],
        );
        self::assertArrayNotHasKey('missingReferences', $payload['extensions'][0]);
        self::assertSame([], $payload['extensions'][0]['orphans'][0]['dynamicCandidates']);
    }

    public function testMarksOrphansWithLiteralHintsAsPossiblyUnused(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport('my_ext', 2, 0, [
            new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:event.ok', [], [new ReferenceOccurrence('event.ok', 'Classes/Service.php', 7)]),
            new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dead'),
        ]));
        $renderer->finish();

        $orphans = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR)['extensions'][0]['orphans'];
        self::assertTrue($orphans[0]['possiblyUnused']);
        self::assertSame([['file' => 'Classes/Service.php', 'line' => 7]], $orphans[0]['literalHints']);
        self::assertFalse($orphans[1]['possiblyUnused']);
    }

    public function testIncludesDynamicCandidatesArrayForMatchingOrphan(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.set',
                    [new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42)],
                ),
            ],
        ));
        $renderer->finish();

        $payload = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        $candidates = $payload['extensions'][0]['orphans'][0]['dynamicCandidates'];
        self::assertCount(1, $candidates);
        self::assertSame('Classes/Utility/DiffUtility.php', $candidates[0]['file']);
        self::assertSame(42, $candidates[0]['line']);
        self::assertSame('history.record.*', $candidates[0]['suggestedSuppression']);
    }

    public function testIncludesMissingReferencesWithOccurrencesWhenEnabled(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, true);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 1,
            orphans: [],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [
                        new ReferenceOccurrence('x', 'Templates/Demo.html', 12),
                        new ReferenceOccurrence('x', 'Classes/Service/Foo.php', 34),
                    ],
                ),
            ],
        ));

        $renderer->finish();

        $payload = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        $missing = $payload['extensions'][0]['missingReferences'];
        self::assertCount(1, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', $missing[0]['key']);
        self::assertCount(2, $missing[0]['occurrences']);
        self::assertSame('Templates/Demo.html', $missing[0]['occurrences'][0]['file']);
        self::assertSame(12, $missing[0]['occurrences'][0]['line']);
    }

    public function testIncludesStatsWhenReportCarriesThem(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 12,
            totalReferenced: 7,
            orphans: [],
            stats: new ReportStats(durationMs: 142, xliffFileCount: 5, referenceSourceFileCount: 8),
        ));
        $renderer->finish();

        $payload = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(
            ['durationMs' => 142, 'xliffFileCount' => 5, 'referenceSourceFileCount' => 8],
            $payload['extensions'][0]['stats'],
        );
    }

    public function testOmitsStatsKeyWhenReportHasNone(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport('my_ext', 0, 0, []));
        $renderer->finish();

        $payload = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('stats', $payload['extensions'][0]);
    }

    public function testAggregatesMultipleExtensionsIntoOneDocument(): void
    {
        $output = new BufferedOutput();
        $renderer = new JsonReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport('ext_a', 1, 0, [new OrphanResult('LLL:EXT:ext_a/.../locallang.xlf:a')]));
        $renderer->renderReport(new OrphanReport('ext_b', 0, 0, []));
        $renderer->finish();

        $payload = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertCount(2, $payload['extensions']);
        self::assertSame('ext_a', $payload['extensions'][0]['extension']);
        self::assertSame('ext_b', $payload['extensions'][1]['extension']);
    }
}
