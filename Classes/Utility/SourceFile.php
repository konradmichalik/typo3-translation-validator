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
 * SourceFile.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class SourceFile
{
    /**
     * Scanners read whole files into memory, and PHP sources additionally
     * expand into an AST an order of magnitude larger than the source. One
     * minified bundle under `Resources/Public` or one generated PHP file is
     * enough to exhaust `memory_limit`, which ends the run with a fatal error
     * instead of a report. Nothing a translation reference lives in comes near
     * this size.
     */
    public const MAX_SIZE = 4 * 1024 * 1024;

    private function __construct() {}

    /**
     * Read a scanned source file, or return `null` when it is unreadable or too
     * large to be worth parsing.
     */
    public static function read(string $path): ?string
    {
        $size = @filesize($path);
        if (false !== $size && $size > self::MAX_SIZE) {
            return null;
        }

        $content = @file_get_contents($path);

        return false !== $content ? $content : null;
    }
}
