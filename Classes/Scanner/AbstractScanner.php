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

use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Utility\SourceFile;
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
    final protected function findFiles(string $path, array $extensions): iterable
    {
        if (!is_dir($path)) {
            return [];
        }

        $finder = (new Finder())
            ->files()
            ->in($path)
            ->ignoreDotFiles(true)
            ->ignoreVCS(true)
            ->sortByName();

        foreach ($extensions as $extension) {
            $finder->name('*.'.$extension);
        }

        return $finder;
    }

    /**
     * Resolve symlinks so that `getRealPath()` on found files stays comparable
     * (macOS `/tmp` → `/private/tmp` is the canonical example).
     */
    final protected function normalizeExtensionRoot(string $extensionPath): string
    {
        $real = realpath($extensionPath);

        return false !== $real ? $real : rtrim($extensionPath, '/');
    }

    /**
     * Strip the (already normalised) extension root from an absolute file path
     * so the report shows `Resources/Private/Templates/Foo.html` rather than
     * `/var/www/html/.Build/14/packages/translation_test/Resources/…`.
     */
    final protected function relativePath(string $extensionRoot, string $absolutePath): string
    {
        return ltrim(substr($absolutePath, strlen($extensionRoot)), '/');
    }

    /**
     * Shared helper: walk a single directory beneath the extension root and
     * yield `[content, relativePath]` pairs, skipping files that fail to read.
     *
     * @param list<string> $extensions file extensions without leading dot
     *
     * @return iterable<array{0: string, 1: string}>
     */
    final protected function readFiles(string $extensionRoot, string $relativeDir, array $extensions): iterable
    {
        foreach ($this->findFiles($extensionRoot.'/'.$relativeDir, $extensions) as $file) {
            $content = SourceFile::read($file->getRealPath());
            if (null === $content) {
                continue;
            }
            yield [$content, $this->relativePath($extensionRoot, $file->getRealPath())];
        }
    }

    /**
     * Shared helper for text-based scanners: collect keyed ``LLL:EXT:`` literals
     * from every matching file beneath the given directories.
     *
     * @param list<string> $directories paths relative to the (normalised) extension root
     * @param list<string> $extensions  file extensions without leading dot
     *
     * @return list<ReferenceOccurrence>
     */
    final protected function collectLllLiterals(string $extensionRoot, array $directories, array $extensions): array
    {
        $occurrences = [];
        foreach ($directories as $directory) {
            foreach ($this->findFiles($extensionRoot.'/'.$directory, $extensions) as $file) {
                $content = SourceFile::read($file->getRealPath());
                if (null === $content) {
                    continue;
                }
                $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
                foreach (LllStringExtractor::extractReferences($content) as [$key, $line]) {
                    $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
                }
            }
        }

        return $occurrences;
    }
}
