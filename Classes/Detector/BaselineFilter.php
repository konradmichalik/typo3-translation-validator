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

namespace KonradMichalik\Typo3TranslationValidator\Detector;

use KonradMichalik\Typo3TranslationValidator\Result\{Baseline, BaselineFilterResult, MissingReferenceResult, OrphanReport, OrphanResult};

/**
 * BaselineFilter.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class BaselineFilter
{
    public function apply(OrphanReport $report, Baseline $baseline): BaselineFilterResult
    {
        $filtered = new OrphanReport(
            extensionKey: $report->extensionKey,
            totalDefined: $report->totalDefined,
            totalReferenced: $report->totalReferenced,
            orphans: $this->filterOrphans($report, $baseline),
            missingReferences: $this->filterMissingReferences($report, $baseline),
            stats: $report->stats,
            pathPrefix: $report->pathPrefix,
        );

        return new BaselineFilterResult(
            $filtered,
            $this->staleOrphans($report, $baseline),
            $this->staleMissingReferences($report, $baseline),
        );
    }

    /**
     * @return list<OrphanResult>
     */
    private function filterOrphans(OrphanReport $report, Baseline $baseline): array
    {
        $new = [];
        foreach ($report->orphans as $orphan) {
            if (!$baseline->containsOrphan($orphan->key)) {
                $new[] = $orphan;
            }
        }

        return $new;
    }

    /**
     * @return list<MissingReferenceResult>
     */
    private function filterMissingReferences(OrphanReport $report, Baseline $baseline): array
    {
        $new = [];
        foreach ($report->missingReferences as $result) {
            $keptOccurrences = [];
            foreach ($result->occurrences as $occurrence) {
                if (!$baseline->containsMissingReference($result->key, $occurrence->file)) {
                    $keptOccurrences[] = $occurrence;
                }
            }
            if ([] !== $keptOccurrences) {
                $new[] = new MissingReferenceResult($result->key, $keptOccurrences);
            }
        }

        return $new;
    }

    /**
     * @return list<string> baselined orphan keys absent from the current report
     */
    private function staleOrphans(OrphanReport $report, Baseline $baseline): array
    {
        $current = [];
        foreach ($report->orphans as $orphan) {
            $current[$orphan->key] = true;
        }

        $stale = [];
        foreach ($baseline->orphanKeys as $key) {
            if (!isset($current[$key])) {
                $stale[] = $key;
            }
        }

        return $stale;
    }

    /**
     * @return list<array{key: string, file: string}> baselined refs absent from the current report
     */
    private function staleMissingReferences(OrphanReport $report, Baseline $baseline): array
    {
        $current = [];
        foreach ($report->missingReferences as $result) {
            foreach ($result->occurrences as $occurrence) {
                $current[$result->key."\0".$occurrence->file] = true;
            }
        }

        $stale = [];
        foreach ($baseline->missingReferences as $reference) {
            if (!isset($current[$reference['key']."\0".$reference['file']])) {
                $stale[] = $reference;
            }
        }

        return $stale;
    }
}
