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

    /**
     * Convert a PascalCase or camelCase identifier to snake_case.
     *
     * `MyExt` -> `my_ext`, `myExt` -> `my_ext`, `my_ext` stays untouched.
     */
    public static function pascalToSnake(string $value): string
    {
        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $value) ?? $value;

        return strtolower($snake);
    }

    /**
     * Return the 1-based line number for a byte offset inside the given content.
     * Non-positive offsets resolve to line 1.
     */
    public static function lineFromByteOffset(string $content, int $offset): int
    {
        if ($offset <= 0) {
            return 1;
        }

        return substr_count($content, "\n", 0, $offset) + 1;
    }
}
