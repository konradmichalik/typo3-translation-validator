<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Detector;

use KonradMichalik\Typo3TranslationValidator\Result\{MissingReferenceResult, ReferenceOccurrence};

use function sprintf;

/**
 * MissingReferenceDetector.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class MissingReferenceDetector
{
    public function __construct(
        private SuppressionMatcher $suppressionMatcher = new SuppressionMatcher(),
    ) {}

    /**
     * @param list<string>              $definedKeys  fully-qualified LLL paths from XLIFF source files
     * @param list<ReferenceOccurrence> $occurrences  references collected by scanners (with file + line)
     * @param list<string>              $suppressions glob patterns whose matches are excluded from the report
     *
     * @return list<MissingReferenceResult>
     */
    public function detect(string $extensionKey, array $definedKeys, array $occurrences, array $suppressions = []): array
    {
        $defined = array_flip($definedKeys);
        $prefix = sprintf('LLL:EXT:%s/', $extensionKey);

        /** @var array<string, list<ReferenceOccurrence>> $byKey */
        $byKey = [];
        foreach ($occurrences as $occurrence) {
            if (!str_starts_with($occurrence->key, $prefix)) {
                continue;
            }
            if (isset($defined[$occurrence->key])) {
                continue;
            }
            if ($this->suppressionMatcher->matches($occurrence->key, $suppressions)) {
                continue;
            }
            $byKey[$occurrence->key][] = $occurrence;
        }

        $missing = [];
        foreach ($byKey as $key => $list) {
            $missing[] = new MissingReferenceResult($key, $list);
        }

        return $missing;
    }
}
