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

use KonradMichalik\Typo3TranslationValidator\Resolver\DomainResolver;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Utility\{SourceFile, StringUtility};

/**
 * DomainReferenceScanner.
 *
 * Finds TYPO3 v14 translation-domain references outside Fluid:
 * `core.messages:labels.depth_0` strings in PHP, TCA, YAML, TypoScript and
 * FlexForm, and the two-argument `->translate('key', 'domain')`. A string only
 * counts when its domain maps to a label file, which keeps arbitrary
 * `foo.bar:baz` text out.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DomainReferenceScanner extends AbstractScanner
{
    private const DIRECTORIES = ['Classes', 'Configuration', 'Resources/Private'];
    private const ROOT_PHP_FILES = ['ext_localconf.php', 'ext_tables.php'];
    private const FILE_EXTENSIONS = ['php', 'yaml', 'yml', 'typoscript', 'tsconfig', 'xml'];

    /** `domain:key`, not part of a longer word, path, URL or `LLL:EXT:` string */
    private const DOMAIN_KEY_PATTERN = '/(?<![\w.\-:\/@$\\\\])([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+):([A-Za-z0-9_][\w.\-]*)/';
    private const TRANSLATE_PATTERN = '/->translate\(\s*([\'"])([^\'"]+)\1\s*,\s*([\'"])([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\3/';

    public function __construct(
        private readonly DomainResolver $domainResolver,
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = [];
        foreach ($this->files($extensionRoot) as $absolutePath) {
            $content = SourceFile::read($absolutePath);
            if (null === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $absolutePath);

            preg_match_all(self::DOMAIN_KEY_PATTERN, $content, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
            foreach ($matches as $match) {
                if (1 === preg_match('/[._\-]$/', $match[2][0])) {
                    continue;
                }
                $this->collect($occurrences, $match[1][0], $match[2][0], $match[0][1], $content, $relativePath, $extensionKey, $extensionRoot);
            }

            preg_match_all(self::TRANSLATE_PATTERN, $content, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
            foreach ($matches as $match) {
                $this->collect($occurrences, $match[4][0], $match[2][0], $match[0][1], $content, $relativePath, $extensionKey, $extensionRoot);
            }
        }

        return $occurrences;
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     */
    private function collect(array &$occurrences, string $domain, string $key, int $offset, string $content, string $relativePath, string $extensionKey, string $extensionRoot): void
    {
        $reference = $this->domainResolver->resolveKnown($domain, $key, $extensionKey, $extensionRoot);
        if (null !== $reference) {
            $occurrences[] = new ReferenceOccurrence($reference, $relativePath, StringUtility::lineFromByteOffset($content, $offset));
        }
    }

    /**
     * @return iterable<string> absolute file paths
     */
    private function files(string $extensionRoot): iterable
    {
        foreach (self::DIRECTORIES as $directory) {
            foreach ($this->findFiles($extensionRoot.'/'.$directory, self::FILE_EXTENSIONS) as $file) {
                yield $file->getRealPath();
            }
        }

        foreach (self::ROOT_PHP_FILES as $name) {
            if (is_file($extensionRoot.'/'.$name)) {
                yield $extensionRoot.'/'.$name;
            }
        }
    }
}
