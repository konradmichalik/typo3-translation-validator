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

use KonradMichalik\Typo3TranslationValidator\Utility\SourceFile;
use Symfony\Component\Finder\Finder;

/**
 * ClassConstantIndexFactory.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ClassConstantIndexFactory
{
    private const SCAN_DIRECTORIES = ['Classes', 'Configuration'];

    /** @var array<string, ClassConstantIndex> keyed by normalised extension path */
    private array $cache = [];

    public function forExtension(string $extensionPath): ClassConstantIndex
    {
        $real = realpath($extensionPath);
        $key = false !== $real ? $real : rtrim($extensionPath, '/');

        return $this->cache[$key] ??= $this->build($key);
    }

    private function build(string $extensionRoot): ClassConstantIndex
    {
        $index = new ClassConstantIndex();
        foreach (self::SCAN_DIRECTORIES as $directory) {
            $path = $extensionRoot.'/'.$directory;
            if (!is_dir($path)) {
                continue;
            }
            $finder = (new Finder())
                ->files()
                ->in($path)
                ->name('*.php')
                ->ignoreDotFiles(true)
                ->ignoreVCS(true)
                ->sortByName();
            foreach ($finder as $file) {
                $content = SourceFile::read($file->getRealPath());
                if (null !== $content) {
                    $index->addSource($content);
                }
            }
        }

        return $index;
    }
}
