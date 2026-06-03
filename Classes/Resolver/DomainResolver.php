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

use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;

use function in_array;
use function is_array;
use function is_string;
use function sprintf;

/**
 * DomainResolver.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DomainResolver
{
    private const SCHEME_LOCALLANG_PREFIX = 'locallang_prefix';
    private const SCHEME_DIRECT = 'direct';

    private const KNOWN_SCHEMES = [self::SCHEME_LOCALLANG_PREFIX, self::SCHEME_DIRECT];

    /** @var array<string, string> */
    private array $schemeCache = [];

    public function __construct(
        private readonly ExtensionConfigLoader $configLoader,
    ) {}

    /**
     * Resolve a domain ref to a full ``LLL:EXT:<ext>/Resources/Private/Language/<file>.xlf:<key>``
     * string. Returns ``null`` when the domain part does not parse as
     * ``ext.file``.
     */
    public function resolveToLll(string $domain, string $key, string $scannedExtensionPath): ?string
    {
        $parts = $this->parseDomain($domain);
        if (null === $parts) {
            return null;
        }

        [$extensionKey, $fileSlug] = $parts;
        $scheme = $this->getScheme($scannedExtensionPath);
        $filename = self::SCHEME_DIRECT === $scheme
            ? sprintf('%s.xlf', $fileSlug)
            : sprintf('locallang_%s.xlf', $fileSlug);

        return sprintf('LLL:EXT:%s/Resources/Private/Language/%s:%s', $extensionKey, $filename, $key);
    }

    /**
     * @return array{0: string, 1: string}|null [extensionKey, fileSlug]
     */
    private function parseDomain(string $domain): ?array
    {
        if (1 !== preg_match('/^([a-z][a-z0-9_]*)\.([a-z][a-z0-9_]*)$/', $domain, $matches)) {
            return null;
        }

        return [$matches[1], $matches[2]];
    }

    private function getScheme(string $scannedExtensionPath): string
    {
        if (isset($this->schemeCache[$scannedExtensionPath])) {
            return $this->schemeCache[$scannedExtensionPath];
        }

        $config = $this->configLoader->load($scannedExtensionPath);
        $orphansSection = is_array($config['orphans'] ?? null) ? $config['orphans'] : [];
        $explicit = $orphansSection['domainNamingScheme'] ?? null;
        if (is_string($explicit) && in_array($explicit, self::KNOWN_SCHEMES, true)) {
            return $this->schemeCache[$scannedExtensionPath] = $explicit;
        }

        return $this->schemeCache[$scannedExtensionPath] = $this->detectFromFilesystem($scannedExtensionPath);
    }

    private function detectFromFilesystem(string $scannedExtensionPath): string
    {
        $languageDir = rtrim($scannedExtensionPath, '/').'/Resources/Private/Language';
        if (!is_dir($languageDir)) {
            return self::SCHEME_LOCALLANG_PREFIX;
        }

        $files = glob($languageDir.'/*.xlf');
        if (false === $files || [] === $files) {
            return self::SCHEME_LOCALLANG_PREFIX;
        }

        $prefixCount = 0;
        $directCount = 0;
        foreach ($files as $file) {
            $name = basename($file);

            // skip translation variants (de.locallang.xlf, pt-br.foo.xlf, ...)
            if (1 === preg_match('/^[a-z]{2,3}(?:[-_][a-zA-Z0-9]+)*\./i', $name)) {
                continue;
            }

            // the default locallang.xlf is neutral — counts for neither scheme
            if ('locallang.xlf' === $name) {
                continue;
            }

            if (str_starts_with($name, 'locallang_')) {
                ++$prefixCount;
            } else {
                ++$directCount;
            }
        }

        return $prefixCount >= $directCount ? self::SCHEME_LOCALLANG_PREFIX : self::SCHEME_DIRECT;
    }
}
