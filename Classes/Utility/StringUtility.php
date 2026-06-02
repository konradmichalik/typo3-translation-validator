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

namespace KonradMichalik\Typo3TranslationValidator\Utility;

/**
 * StringUtility.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class StringUtility
{
    private function __construct() {}

    /**
     * Split a comma-separated string into a trimmed, deduplicated list, dropping empty values.
     *
     * @return list<string>
     */
    public static function splitCsv(string $value): array
    {
        if ('' === $value) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            static fn (string $item): bool => '' !== $item,
        ));
    }
}
