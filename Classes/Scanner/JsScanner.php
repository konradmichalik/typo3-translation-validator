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

use KonradMichalik\Typo3TranslationValidator\Resolver\ReferenceNormalizer;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Utility\StringUtility;

use function str_contains;

/**
 * JsScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class JsScanner extends AbstractScanner
{
    private const PUBLIC_DIR = 'Resources/Public';
    private const FILE_EXTENSIONS = ['js', 'mjs', 'json'];
    private const SCRIPT_EXTENSIONS = ['js', 'mjs'];
    private const TYPO3_LANG_PATTERN = '/TYPO3\.lang(?:\?\.)?\[\s*[\'"]([^\'"]+)[\'"]\s*\]/';

    public function __construct(
        private readonly ReferenceNormalizer $normalizer,
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = $this->collectLllLiterals($extensionRoot, [self::PUBLIC_DIR], self::FILE_EXTENSIONS);

        foreach ($this->findFiles($extensionRoot.'/'.self::PUBLIC_DIR, self::SCRIPT_EXTENSIONS) as $file) {
            $content = @file_get_contents($file->getRealPath());
            if (false === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach ($this->extractInlineLang($content, $extensionKey, $relativePath) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * @return iterable<ReferenceOccurrence>
     */
    private function extractInlineLang(string $content, string $extensionKey, string $relativePath): iterable
    {
        preg_match_all(self::TYPO3_LANG_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-empty-string, 1: int<-1, max>}> $captures */
        $captures = $matches[1];
        foreach ($captures as [$key, $offset]) {
            if (str_contains($key, 'LLL:EXT:')) {
                continue;
            }
            yield new ReferenceOccurrence(
                $this->normalizer->normalize($key, null, $extensionKey),
                $relativePath,
                StringUtility::lineFromByteOffset($content, $offset),
            );
        }
    }
}
