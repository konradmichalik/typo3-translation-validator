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

namespace KonradMichalik\Typo3TranslationValidator\Result;

/**
 * ExtensionScan.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ExtensionScan
{
    /**
     * One extension's raw scan outcome, before orphan detection — which cannot
     * run until every extension of the run has been scanned, because a key is
     * only an orphan when *no* scanned extension references it.
     *
     * Reference occurrences are deliberately not kept: missing-reference
     * detection is per-extension and has already consumed them, so a
     * `--vendor` run over many extensions retains key strings only.
     *
     * @param list<string>                    $definedKeys       fully-qualified LLL paths from this extension's XLIFF sources
     * @param list<string>                    $referencedKeys    distinct references found in this extension's sources
     * @param list<MissingReferenceResult>    $missingReferences already detected, empty unless `--include-missing`
     * @param list<string>                    $suppressions      key globs from this extension's YAML
     * @param ReportStats                     $stats             covers collecting, scanning and missing-reference detection
     * @param list<DynamicReferenceCandidate> $dynamicCandidates same-extension dynamic-key construction sites,
     *                                                           used to annotate orphans once detected against
     *                                                           the run-wide referenced set
     */
    public function __construct(
        public string $extensionKey,
        public array $definedKeys,
        public array $referencedKeys,
        public array $missingReferences,
        public array $suppressions,
        public ReportStats $stats,
        public string $pathPrefix,
        public array $dynamicCandidates = [],
    ) {}
}
