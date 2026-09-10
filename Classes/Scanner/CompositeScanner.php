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

namespace KonradMichalik\Typo3TranslationValidator\Scanner;

use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence};

/**
 * CompositeScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class CompositeScanner
{
    /**
     * @param iterable<ScannerInterface> $scanners injected via the `typo3_translation_validator.scanner` DI tag
     */
    public function __construct(
        private iterable $scanners,
    ) {}

    /**
     * Run every registered scanner against the extension and merge their findings.
     *
     * @return list<ReferenceOccurrence>
     */
    public function scan(string $extensionKey, string $extensionPath): array
    {
        $occurrences = [];
        foreach ($this->scanners as $scanner) {
            foreach ($scanner->scan($extensionKey, $extensionPath) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * Run {@see DynamicCandidateProviderInterface::scanDynamicCandidates()} on
     * every registered scanner that implements it, merging their findings.
     * Scanners that don't implement the interface are silently skipped.
     *
     * @return list<DynamicReferenceCandidate>
     */
    public function scanDynamicCandidates(string $extensionKey, string $extensionPath): array
    {
        $candidates = [];
        foreach ($this->scanners as $scanner) {
            if (!$scanner instanceof DynamicCandidateProviderInterface) {
                continue;
            }
            foreach ($scanner->scanDynamicCandidates($extensionKey, $extensionPath) as $candidate) {
                $candidates[] = $candidate;
            }
        }

        return $candidates;
    }
}
