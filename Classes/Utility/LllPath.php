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
    private const PATTERN = '/^LLL:EXT:[^\/]+\/(.+?\.(?:xlf|xliff)):(.+)$/';

    /**
     * A TYPO3 translation file prefixes the source filename with a BCP-47
     * language tag: ``de.locallang.xlf``, ``pt-br.locallang_db.xlf``,
     * ``zh-Hant.locallang.xlf``. The trailing extension match is what separates a
     * variant from a *source* file whose own name happens to start with two or
     * three letters — ``db.xlf``, ``be.xlf`` and ``js.xlf`` are source files,
     * not German/Belarusian/Japanese translations.
     */
    private const LANGUAGE_VARIANT_PATTERN = '/^[a-z]{2,3}(?:[-_][a-zA-Z0-9]{2,8})*\..+\.(?:xlf|xliff)$/i';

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

    /**
     * Whether the given XLIFF filename is a translation of another file rather
     * than a source file, following the convention documented in the
     * {@link https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html TYPO3 XLIFF format reference}.
     *
     * Underscores are accepted in the language tag because TYPO3 occasionally
     * normalises tags that way internally.
     */
    public static function isLanguageVariantFilename(string $filename): bool
    {
        return 1 === preg_match(self::LANGUAGE_VARIANT_PATTERN, $filename);
    }
}
