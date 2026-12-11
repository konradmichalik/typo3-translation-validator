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

use Symfony\Component\Finder\Finder;

/**
 * SourceFinder.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class SourceFinder
{
    /**
     * Third-party trees an extension may ship: a frontend toolchain below
     * `Resources/` or a nested Composer install. Their templates and scripts
     * are not the extension's own references, and walking them dominates the
     * run time.
     */
    private const EXCLUDED_DIRECTORIES = ['node_modules', 'vendor'];

    private function __construct() {}

    /**
     * Finder over the files below one or more directories, without dot files,
     * VCS metadata and third-party trees, in a stable order.
     *
     * @param string|list<string> $directories
     */
    public static function files(string|array $directories): Finder
    {
        return (new Finder())
            ->files()
            ->in($directories)
            ->exclude(self::EXCLUDED_DIRECTORIES)
            ->ignoreDotFiles(true)
            ->ignoreVCS(true)
            ->sortByName();
    }
}
