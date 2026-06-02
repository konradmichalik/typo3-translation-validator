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

use SplFileInfo;
use Symfony\Component\Finder\Finder;

use function strlen;

/**
 * AbstractScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
abstract class AbstractScanner implements ScannerInterface
{
    /**
     * Shared helper: walk a path and yield files matching the given extensions.
     *
     * Returns an empty iterable when the path does not exist — callers do not need
     * to guard against missing directories.
     *
     * @param list<string> $extensions file extensions without leading dot, e.g. ['html', 'xhtml']
     *
     * @return iterable<SplFileInfo>
     */
    protected function findFiles(string $path, array $extensions): iterable
    {
        if (!is_dir($path)) {
            return [];
        }

        $finder = (new Finder())
            ->files()
            ->in($path)
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        foreach ($extensions as $extension) {
            $finder->name('*.'.$extension);
        }

        return $finder;
    }

    /**
     * Resolve symlinks so that `getRealPath()` on found files stays comparable
     * (macOS `/tmp` → `/private/tmp` is the canonical example).
     */
    protected function normalizeExtensionRoot(string $extensionPath): string
    {
        $real = realpath($extensionPath);

        return false !== $real ? $real : rtrim($extensionPath, '/');
    }

    /**
     * Strip the (already normalised) extension root from an absolute file path
     * so the report shows `Resources/Private/Templates/Foo.html` rather than
     * `/var/www/html/.Build/14/packages/translation_test/Resources/…`.
     */
    protected function relativePath(string $extensionRoot, string $absolutePath): string
    {
        return ltrim(substr($absolutePath, strlen($extensionRoot)), '/');
    }
}
