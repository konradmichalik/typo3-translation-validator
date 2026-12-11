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

use KonradMichalik\Typo3TranslationValidator\Result\{OrphanReport, OrphanResult};
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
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

    /**
     * Keys and paths are read out of the scanned extension's own files, so they
     * reach the terminal as untrusted text. Two things have to be neutralised:
     * Symfony's formatter would *interpret* `<fg=green>`-style markup and let a
     * file forge report styling, and PHP double-quoted literals can carry raw
     * C0 control bytes (via `stripcslashes()`) that move the cursor, clear the
     * screen or set the window title.
     */
    private static function safe(string $value): string
    {
        return OutputFormatter::escape(
            preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? $value,
        );
    }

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
        /** @var array<string, list<OrphanResult>> $byFile */
        $byFile = [];
        $seenKeys = [];
        foreach ($report->orphans as $orphan) {
            if (isset($seenKeys[$orphan->key])) {
                continue;
            }
            $seenKeys[$orphan->key] = true;

            [$file] = LllPath::split($orphan->key);
            $byFile[$file] ??= [];
            $byFile[$file][] = $orphan;
        }

        $uniqueCount = 0;
        $uncertainCount = 0;
        foreach ($byFile as $file => $orphans) {
            $uniqueCount += count($orphans);
            $uncertainCount += count(array_filter($orphans, static fn (OrphanResult $orphan): bool => $orphan->isUncertain()));
            $this->io->writeln(sprintf('<fg=cyan>%s</> <fg=gray>(%d orphan%s)</>', self::safe($file), count($orphans), 1 === count($orphans) ? '' : 's'));
            foreach ($orphans as $orphan) {
                [, $shortKey] = LllPath::split($orphan->key);
                $this->io->writeln(sprintf('    - %s', self::safe($shortKey)));
                $this->renderHints($orphan);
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

        if ($uncertainCount > 0) {
            $this->io->writeln(sprintf(
                '%d of them only appear as a string literal or dynamic key (possibly unused, listed with a hint). The other %d have no trace.',
                $uncertainCount,
                $uniqueCount - $uncertainCount,
            ));
        }

        $this->io->block(
            'Some entries may be false positives. '
            .'See https://github.com/konradmichalik/typo3-translation-validator/blob/main/Documentation/Reference/Limitations.rst',
            'INFO',
            'fg=default',
            ' ',
            true,
        );
    }

    private function renderHints(OrphanResult $orphan): void
    {
        foreach ($orphan->literalHints as $hint) {
            $this->io->writeln(sprintf(
                '      <fg=gray>↳ possibly unused: the key also appears as a string literal at %s:%d</>',
                self::safe($hint->file),
                $hint->line,
            ));
        }
        foreach ($orphan->dynamicCandidates as $candidate) {
            $this->io->writeln(sprintf(
                '      <fg=gray>↳ possibly referenced dynamically: %s:%d (suggested suppression: %s*)</>',
                self::safe($candidate->file),
                $candidate->line,
                self::safe($candidate->staticPrefix),
            ));
        }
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
            $this->io->writeln(sprintf('<fg=cyan>%s</> <fg=gray>(%d missing reference%s)</>', self::safe($file), count($entries), 1 === count($entries) ? '' : 's'));
            foreach ($entries as $entry) {
                $this->io->writeln(sprintf('    - <fg=gray>line %d:</> %s', $entry['line'], self::safe($entry['key'])));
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
