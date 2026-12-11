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
use Symfony\Component\Console\Output\OutputInterface;

/**
 * JsonReportRenderer.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class JsonReportRenderer implements ReportRendererInterface
{
    /** @var list<array<string, mixed>> */
    private array $payloads = [];

    public function __construct(
        private readonly OutputInterface $output,
        private readonly bool $includeMissing,
    ) {}

    public function renderReport(OrphanReport $report): void
    {
        $payload = [
            'extension' => $report->extensionKey,
            'totalDefined' => $report->totalDefined,
            'totalReferenced' => $report->totalReferenced,
            'orphans' => array_map(
                static fn ($orphan) => [
                    'key' => $orphan->key,
                    'possiblyUnused' => $orphan->isUncertain(),
                    'literalHints' => array_map(
                        static fn ($hint) => ['file' => $hint->file, 'line' => $hint->line],
                        $orphan->literalHints,
                    ),
                    'dynamicCandidates' => array_map(
                        static fn ($candidate) => [
                            'file' => $candidate->file,
                            'line' => $candidate->line,
                            'suggestedSuppression' => $candidate->staticPrefix.'*',
                        ],
                        $orphan->dynamicCandidates,
                    ),
                ],
                $report->orphans,
            ),
        ];

        if ($this->includeMissing) {
            $payload['missingReferences'] = array_map(
                static fn ($missing) => [
                    'key' => $missing->key,
                    'occurrences' => array_map(
                        static fn ($occurrence) => [
                            'file' => $occurrence->file,
                            'line' => $occurrence->line,
                        ],
                        $missing->occurrences,
                    ),
                ],
                $report->missingReferences,
            );
        }

        if (null !== $report->stats) {
            $payload['stats'] = [
                'durationMs' => $report->stats->durationMs,
                'xliffFileCount' => $report->stats->xliffFileCount,
                'referenceSourceFileCount' => $report->stats->referenceSourceFileCount,
            ];
        }

        $this->payloads[] = $payload;
    }

    public function finish(): void
    {
        // Keys come from third-party XLIFF and PHP sources; a stray non-UTF-8
        // byte must not crash the report half-way through and break the
        // consuming pipeline.
        $this->output->writeln(json_encode(
            ['extensions' => $this->payloads],
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR,
        ));
    }
}
