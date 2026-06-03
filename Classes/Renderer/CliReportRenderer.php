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

namespace KonradMichalik\Typo3TranslationValidator\Renderer;

use KonradMichalik\Typo3TranslationValidator\Result\OrphanReport;
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function in_array;
use function sprintf;

/**
 * CliReportRenderer.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class CliReportRenderer implements ReportRendererInterface
{
    public function __construct(
        private SymfonyStyle $io,
        private bool $includeMissing,
    ) {}

    public function renderReport(OrphanReport $report): void
    {
        $this->io->section(sprintf('Extension: %s', $report->extensionKey));

        if ($report->hasOrphans()) {
            $this->renderOrphans($report);
        }

        if ($this->includeMissing && $report->hasMissingReferences()) {
            $this->renderMissing($report);
        }

        if (!$report->hasOrphans() && (!$this->includeMissing || !$report->hasMissingReferences())) {
            $this->io->success(sprintf(
                'Clean (%d defined, %d referenced).',
                $report->totalDefined,
                $report->totalReferenced,
            ));
        }

        $this->renderStatsIfVerbose($report);
    }

    public function finish(): void {}

    private function renderStatsIfVerbose(OrphanReport $report): void
    {
        if (null === $report->stats || !$this->io->isVerbose()) {
            return;
        }

        $this->io->writeln(sprintf(
            '<fg=gray>Scanned %d XLIFF file(s), %d reference source(s) in %d ms — %d keys defined, %d referenced.</>',
            $report->stats->xliffFileCount,
            $report->stats->referenceSourceFileCount,
            $report->stats->durationMs,
            $report->totalDefined,
            $report->totalReferenced,
        ));
        $this->io->newLine();
    }

    private function renderOrphans(OrphanReport $report): void
    {
        /** @var array<string, list<string>> $byFile */
        $byFile = [];
        foreach ($report->orphans as $orphan) {
            [$file, $shortKey] = LllPath::split($orphan->key);
            if (!isset($byFile[$file])) {
                $byFile[$file] = [];
            }
            if (!in_array($shortKey, $byFile[$file], true)) {
                $byFile[$file][] = $shortKey;
            }
        }

        $uniqueCount = 0;
        foreach ($byFile as $file => $keys) {
            $uniqueCount += count($keys);
            $this->io->writeln(sprintf('<fg=cyan>%s</> <fg=gray>(%d orphan%s)</>', $file, count($keys), 1 === count($keys) ? '' : 's'));
            foreach ($keys as $key) {
                $this->io->writeln(sprintf('    - %s', $key));
            }
            $this->io->newLine();
        }

        $this->io->warning(sprintf(
            'Found %d orphan key(s) across %d XLIFF file(s) — %d defined, %d referenced.',
            $uniqueCount,
            count($byFile),
            $report->totalDefined,
            $report->totalReferenced,
        ));

        $this->io->block(
            'Some entries may be false positives. '
            .'See https://github.com/konradmichalik/typo3-translation-validator/blob/main/Documentation/Reference/Limitations.rst',
            'INFO',
            'fg=default',
            ' ',
            true,
        );
    }

    private function renderMissing(OrphanReport $report): void
    {
        /** @var array<string, list<array{line: int, key: string}>> $byFile */
        $byFile = [];
        foreach ($report->missingReferences as $missing) {
            [, $shortKey] = LllPath::split($missing->key);
            foreach ($missing->occurrences as $occurrence) {
                $byFile[$occurrence->file][] = [
                    'line' => $occurrence->line,
                    'key' => $shortKey,
                ];
            }
        }

        $occurrenceCount = 0;
        foreach ($byFile as $file => $entries) {
            $occurrenceCount += count($entries);
            $this->io->writeln(sprintf('<fg=cyan>%s</> <fg=gray>(%d missing reference%s)</>', $file, count($entries), 1 === count($entries) ? '' : 's'));
            foreach ($entries as $entry) {
                $this->io->writeln(sprintf('    - <fg=gray>line %d:</> %s', $entry['line'], $entry['key']));
            }
            $this->io->newLine();
        }

        $this->io->warning(sprintf(
            'Found %d missing reference(s) across %d occurrence(s) in %d source file(s).',
            count($report->missingReferences),
            $occurrenceCount,
            count($byFile),
        ));

        $this->io->block(
            'Cross-extension references are filtered; remaining entries may still be false positives. '
            .'See https://github.com/konradmichalik/typo3-translation-validator/blob/main/Documentation/Reference/MissingReferences.rst',
            'INFO',
            'fg=default',
            ' ',
            true,
        );
    }
}
