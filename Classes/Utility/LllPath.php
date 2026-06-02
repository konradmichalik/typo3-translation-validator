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
 * LllPath.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllPath
{
    private const PATTERN = '/^LLL:EXT:[^\/]+\/(.+?\.xli?f):(.+)$/';

    private function __construct() {}

    /**
     * Split a fully-qualified ``LLL:EXT:<ext>/<path>.xlf:<key>`` reference into
     * the relative XLIFF path and the short key. Returns ``['', $raw]`` on
     * parse failure so callers always get a string pair without nullability.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $reference): array
    {
        if (1 !== preg_match(self::PATTERN, $reference, $matches)) {
            return ['', $reference];
        }

        return [$matches[1], $matches[2]];
    }

    /**
     * Same as {@see split()} but returns just the short key after the last
     * colon, or ``null`` when the reference does not parse as a valid LLL path.
     */
    public static function shortKey(string $reference): ?string
    {
        [$file, $key] = self::split($reference);

        return '' !== $file ? $key : null;
    }
}
