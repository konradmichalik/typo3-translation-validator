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

use KonradMichalik\Typo3TranslationValidator\Renderer\CliReportRenderer;
use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, MissingReferenceResult, OrphanReport, OrphanResult, ReferenceOccurrence, ReportStats};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\{BufferedOutput, OutputInterface};
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * CliReportRendererTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class CliReportRendererTest extends TestCase
{
    private BufferedOutput $output;

    private SymfonyStyle $io;

    protected function setUp(): void
    {
        $this->output = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, true);
        $this->io = new SymfonyStyle(new ArrayInput([]), $this->output);
    }

    public function testRendersCleanSuccessBlockWhenNoFindings(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

        $renderer->renderReport(new OrphanReport('my_ext', 12, 7, []));

        $output = $this->output->fetch();
        self::assertStringContainsString('Extension: my_ext', $output);
        self::assertStringContainsString('Clean (12 defined, 7 referenced)', $output);
    }

    public function testRendersOrphansGroupedByFile(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 3,
            totalReferenced: 1,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a'),
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b'),
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:c'),
            ],
        ));

        $output = $this->output->fetch();
        self::assertStringContainsString('Resources/Private/Language/locallang.xlf', $output);
        self::assertStringContainsString('(2 orphans)', $output);
        self::assertStringContainsString('Resources/Private/Language/locallang_db.xlf', $output);
        self::assertStringContainsString('(1 orphan)', $output);
        self::assertStringContainsString('- a', $output);
        self::assertStringContainsString('- b', $output);
        self::assertStringContainsString('- c', $output);
        self::assertStringContainsString('Found 3 orphan key(s) across 2 XLIFF file(s)', $output);
    }

    public function testRendersDynamicCandidateHintBelowMatchingOrphan(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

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

        $output = $this->output->fetch();
        self::assertStringContainsString('Classes/Utility/DiffUtility.php:42', $output);
        self::assertStringContainsString('history.record.*', $output);
    }

    public function testRendersLiteralHintAndSplitsTheSummary(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 2,
            totalReferenced: 0,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:event.ok', [], [new ReferenceOccurrence('event.ok', 'Classes/Service.php', 7)]),
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dead'),
            ],
        ));

        $output = $this->output->fetch();
        self::assertStringContainsString('string literal at Classes/Service.php:7', $output);
        self::assertStringContainsString('1 of them only appear as a string literal or dynamic key', $output);
        self::assertStringContainsString('The other 1 have no trace', $output);
    }

    public function testOmitsDynamicCandidateHintWhenOrphanHasNoMatch(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a')],
        ));

        self::assertStringNotContainsString('↳', $this->output->fetch());
    }

    public function testSkipsMissingSectionWhenIncludeMissingDisabled(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 1,
            orphans: [],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [new ReferenceOccurrence('typo', 'Classes/Demo.php', 42)],
                ),
            ],
        ));

        self::assertStringNotContainsString('line 42', $this->output->fetch());
    }

    public function testRendersMissingReferencesWithLines(): void
    {
        $renderer = new CliReportRenderer($this->io, true);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 1,
            orphans: [],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [
                        new ReferenceOccurrence('typo', 'Classes/Demo.php', 42),
                        new ReferenceOccurrence('typo', 'Classes/Demo.php', 99),
                    ],
                ),
            ],
        ));

        $output = $this->output->fetch();
        self::assertStringContainsString('Classes/Demo.php', $output);
        self::assertStringContainsString('(2 missing references)', $output);
        self::assertStringContainsString('line 42', $output);
        self::assertStringContainsString('line 99', $output);
        self::assertStringContainsString('Found 1 missing reference(s) across 2 occurrence(s)', $output);
    }

    public function testRendersStatsLineOnlyInVerboseMode(): void
    {
        $verboseOutput = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE, true);
        $verboseIo = new SymfonyStyle(new ArrayInput([]), $verboseOutput);
        $renderer = new CliReportRenderer($verboseIo, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 12,
            totalReferenced: 7,
            orphans: [],
            stats: new ReportStats(durationMs: 142, xliffFileCount: 4, referenceSourceFileCount: 18),
        ));

        self::assertStringContainsString(
            'Scanned 4 XLIFF file(s), 18 reference source(s) in 142 ms — 12 keys defined, 7 referenced.',
            $verboseOutput->fetch(),
        );
    }

    public function testOmitsStatsLineInNormalVerbosity(): void
    {
        $renderer = new CliReportRenderer($this->io, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 1,
            orphans: [],
            stats: new ReportStats(durationMs: 100, xliffFileCount: 1, referenceSourceFileCount: 1),
        ));

        self::assertStringNotContainsString('Scanned 1 XLIFF', $this->output->fetch());
    }

    public function testNeutralisesFormatterMarkupAndControlBytesComingFromScannedFiles(): void
    {
        // Keys are read out of the scanned extension's own XLIFF and PHP
        // sources. Symfony's formatter would interpret `<fg=...>` markup and let
        // a file forge report styling, and PHP double-quoted literals can carry
        // raw ESC bytes that clear the screen or set the window title.
        $output = new BufferedOutput(decorated: true);
        $renderer = new CliReportRenderer(new SymfonyStyle(new ArrayInput([]), $output), false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult("LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:\x1b[2J<bg=red;fg=white>FAKE OK</>"),
            ],
        ));

        $text = $output->fetch();
        self::assertStringNotContainsString("\x1b[2J", $text);
        // Present as literal text: had the formatter interpreted the tags they
        // would have been replaced by SGR sequences instead.
        self::assertStringContainsString('<bg=red;fg=white>FAKE OK</>', $text);
    }
}
