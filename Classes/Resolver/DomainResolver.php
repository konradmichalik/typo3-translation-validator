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

namespace KonradMichalik\Typo3TranslationValidator\Resolver;

use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionPathResolver;
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;
use Symfony\Component\Finder\Finder;

use function dirname;
use function sprintf;

/**
 * DomainResolver.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DomainResolver
{
    private const DOMAIN_PATTERN = '/^([a-z0-9_]+)((?:\.[a-z0-9_]+)+)$/';
    private const LANGUAGE_DIR = 'Resources/Private/Language';
    private const SETS_DIR = 'Configuration/Sets';

    /** @var array<string, array<string, string>> extension root => domain => file relative to the root */
    private array $domainMaps = [];

    public function __construct(
        private readonly ExtensionPathResolver $pathResolver,
    ) {}

    /**
     * Resolve a domain ref to a full ``LLL:EXT:<ext>/<file>.xlf:<key>`` string.
     * Returns ``null`` when the domain is malformed or names an extension that
     * is not installed. A domain no label file maps to still resolves, to the
     * file TYPO3's naming convention would put it in, so that the missing
     * reference can be reported.
     */
    public function resolveToLll(string $domain, string $key, string $scannedExtensionKey, string $scannedExtensionPath): ?string
    {
        return $this->resolve($domain, $key, $scannedExtensionKey, $scannedExtensionPath, false);
    }

    /**
     * Like {@see resolveToLll()}, but only for a domain some label file of its
     * extension actually maps to. For strings that merely look like a
     * ``domain:key`` pair, where a guess would turn noise into references.
     */
    public function resolveKnown(string $domain, string $key, string $scannedExtensionKey, string $scannedExtensionPath): ?string
    {
        return $this->resolve($domain, $key, $scannedExtensionKey, $scannedExtensionPath, true);
    }

    private function resolve(string $domain, string $key, string $scannedExtensionKey, string $scannedExtensionPath, bool $knownOnly): ?string
    {
        if (1 !== preg_match(self::DOMAIN_PATTERN, $domain, $matches)) {
            return null;
        }

        $extensionKey = $matches[1];
        $root = $extensionKey === $scannedExtensionKey
            ? rtrim($scannedExtensionPath, '/')
            : $this->findExtensionRoot($extensionKey);
        if (null === $root) {
            return null;
        }

        $file = $this->domainMap($extensionKey, $root)[$domain] ?? ($knownOnly ? null : $this->conventionalFile(substr($matches[2], 1)));
        if (null === $file) {
            return null;
        }

        return sprintf('LLL:EXT:%s/%s:%s', $extensionKey, $file, $key);
    }

    private function findExtensionRoot(string $extensionKey): ?string
    {
        try {
            return $this->pathResolver->resolve($extensionKey);
        } catch (ExtensionNotFoundException) {
            return null;
        }
    }

    /**
     * Mirrors core's TranslationDomainMapper: every label file of the extension
     * maps to one domain, and where several files map to the same one a file
     * without `locallang` in its name wins over `locallang_*`, which wins over
     * the plain `locallang.xlf`.
     *
     * @return array<string, string> domain => file relative to the extension root
     */
    private function domainMap(string $extensionKey, string $root): array
    {
        if (isset($this->domainMaps[$root])) {
            return $this->domainMaps[$root];
        }

        $map = [];
        foreach ($this->labelFiles($root) as $relative => $resource) {
            $domain = $extensionKey.'.'.$resource;
            if (!isset($map[$domain]) || $this->priority($relative) >= $this->priority($map[$domain])) {
                $map[$domain] = $relative;
            }
        }

        return $this->domainMaps[$root] = $map;
    }

    /**
     * @return array<string, string> file relative to the extension root => resource part of its domain
     */
    private function labelFiles(string $root): array
    {
        $files = [];
        foreach ($this->sourceFiles($root.'/'.self::LANGUAGE_DIR, ['*.xlf', '*.xliff']) as $path) {
            $files[self::LANGUAGE_DIR.'/'.$path] = $this->resourceOfLanguageFile($path);
        }

        // Only `<Name>/labels.xlf` directly below the sets directory is a set label file.
        foreach ($this->sourceFiles($root.'/'.self::SETS_DIR, ['labels.xlf']) as $path) {
            if (1 === substr_count($path, '/')) {
                $files[self::SETS_DIR.'/'.$path] = 'sets.'.$this->toSnakeCase(dirname($path));
            }
        }

        return $files;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string> paths relative to the directory, translation variants left out
     */
    private function sourceFiles(string $directory, array $names): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $paths = [];
        foreach ((new Finder())->files()->in($directory)->name($names)->sortByName() as $file) {
            if (!LllPath::isLanguageVariantFilename($file->getFilename())) {
                $paths[] = $file->getRelativePathname();
            }
        }

        return $paths;
    }

    private function resourceOfLanguageFile(string $pathInLanguageDir): string
    {
        $parts = array_map($this->toSnakeCase(...), explode('/', $pathInLanguageDir));
        $name = (string) preg_replace('/\.[a-z0-9]+$/i', '', array_pop($parts));

        $parts[] = match (true) {
            'locallang' === $name => 'messages',
            str_starts_with($name, 'locallang_') => substr($name, 10),
            default => $name,
        };

        return implode('.', $parts);
    }

    private function priority(string $file): int
    {
        $name = basename($file);

        return match (true) {
            !str_contains($name, 'locallang') => 3,
            str_starts_with($name, 'locallang_') => 2,
            default => 1,
        };
    }

    /**
     * TYPO3's naming convention for a domain no label file maps to, so that the
     * missing reference can still be reported against the file it would live in.
     */
    private function conventionalFile(string $resource): string
    {
        $parts = explode('.', $resource);
        $last = array_pop($parts);
        $directories = array_map(
            static fn (string $part): string => str_replace(' ', '', ucwords(str_replace('_', ' ', $part))),
            $parts,
        );

        return implode('/', [self::LANGUAGE_DIR, ...$directories, 'messages' === $last ? 'locallang.xlf' : 'locallang_'.$last.'.xlf']);
    }

    private function toSnakeCase(string $input): string
    {
        return str_replace('-', '_', strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $input)));
    }
}
