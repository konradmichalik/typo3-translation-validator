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

use KonradMichalik\Typo3TranslationValidator\Result\OrphanResult;

/**
 * OrphanDetector.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class OrphanDetector
{
    public function __construct(
        private SuppressionMatcher $suppressionMatcher = new SuppressionMatcher(),
    ) {}

    /**
     * @param list<string> $definedKeys    fully-qualified LLL paths from XLIFF source files
     * @param list<string> $referencedKeys fully-qualified LLL paths collected by scanners
     * @param list<string> $suppressions   glob patterns whose matches are excluded from the report
     *
     * @return list<OrphanResult>
     */
    public function detect(array $definedKeys, array $referencedKeys, array $suppressions = []): array
    {
        $referenced = array_flip($referencedKeys);

        $orphans = [];
        foreach ($definedKeys as $key) {
            if (isset($referenced[$key])) {
                continue;
            }
            if ($this->suppressionMatcher->matches($key, $suppressions)) {
                continue;
            }
            $orphans[] = new OrphanResult($key);
        }

        return $orphans;
    }
}
