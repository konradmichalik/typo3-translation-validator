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

use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;

/**
 * SuppressionMatcher.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class SuppressionMatcher
{
    /**
     * Each pattern is matched against two forms of the reference so projects
     * can keep their config terse:
     *
     *   - the full LLL path (``LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo.bar``)
     *   - the bare key after the last colon (``foo.bar``)
     *
     * Glob syntax follows PHP's {@see fnmatch()}: ``*`` matches any sequence
     * (including ``/``), ``?`` matches a single character, everything else is
     * literal. Matching is anchored (full match required).
     *
     * @param list<string> $patterns
     */
    public function matches(string $reference, array $patterns): bool
    {
        if ([] === $patterns) {
            return false;
        }

        $shortKey = LllPath::shortKey($reference);
        foreach ($patterns as $pattern) {
            if ('' === $pattern) {
                continue;
            }
            if (fnmatch($pattern, $reference)) {
                return true;
            }
            if (null !== $shortKey && fnmatch($pattern, $shortKey)) {
                return true;
            }
        }

        return false;
    }
}
