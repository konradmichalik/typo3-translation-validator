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

use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, OrphanResult};
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;

/**
 * DynamicCandidateMatcher.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class DynamicCandidateMatcher
{
    /**
     * Annotate each orphan with the dynamic-key construction sites whose
     * static prefix matches its bare key — a hint that it may be a false
     * positive rather than a genuinely dead key. Callers are expected to
     * pass only same-extension candidates; cross-extension prefix matches
     * would be coincidental noise.
     *
     * @param list<OrphanResult>              $orphans
     * @param list<DynamicReferenceCandidate> $candidates
     *
     * @return list<OrphanResult>
     */
    public function annotate(array $orphans, array $candidates): array
    {
        if ([] === $candidates) {
            return $orphans;
        }

        return array_map(
            fn (OrphanResult $orphan): OrphanResult => $this->annotateOne($orphan, $candidates),
            $orphans,
        );
    }

    /**
     * @param list<DynamicReferenceCandidate> $candidates
     */
    private function annotateOne(OrphanResult $orphan, array $candidates): OrphanResult
    {
        $shortKey = LllPath::shortKey($orphan->key);
        if (null === $shortKey) {
            return $orphan;
        }

        $matches = array_values(array_filter(
            $candidates,
            static fn (DynamicReferenceCandidate $candidate): bool => str_starts_with($shortKey, $candidate->staticPrefix),
        ));

        return [] === $matches ? $orphan : new OrphanResult($orphan->key, $matches, $orphan->literalHints);
    }
}
