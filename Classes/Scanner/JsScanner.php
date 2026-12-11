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

use KonradMichalik\Typo3TranslationValidator\Resolver\{DomainResolver, ReferenceNormalizer};
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Service\DefinedKeyCollector;
use KonradMichalik\Typo3TranslationValidator\Utility\{SourceFile, StringUtility};

use function sprintf;
use function str_contains;
use function strlen;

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

    /**
     * Ways a script reads a bare label key from `TYPO3.lang`: bracket access,
     * property access and the `lll()` helper of `@typo3/core/lit-helper.js`.
     */
    private const BARE_KEY_PATTERNS = [
        '/TYPO3\.lang(?:\?\.)?\[\s*[\'"]([^\'"]+)[\'"]\s*\]/',
        '/TYPO3\.lang\??\.([A-Za-z_$][\w$]*)(?![\w$]|\s*[.(]|\s*=(?!=))/',
        '/(?<![\w$.])lll\(\s*[\'"]([^\'"]+)[\'"]/',
    ];
    private const LABELS_IMPORT_PATTERN = '/import\s+([A-Za-z_$][\w$]*)\s+from\s*[\'"]~labels\/([^\'"]+)[\'"]/';

    /** Chars to inspect right after a match for a trailing `||`/`??` fallback. */
    private const FALLBACK_LOOKAHEAD = 16;

    public function __construct(
        private readonly ReferenceNormalizer $normalizer,
        private readonly DomainResolver $domainResolver,
        private readonly DefinedKeyCollector $keyCollector,
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = $this->collectLllLiterals($extensionRoot, [self::PUBLIC_DIR], self::FILE_EXTENSIONS);

        $definingFiles = null;
        foreach ($this->findFiles($extensionRoot.'/'.self::PUBLIC_DIR, self::SCRIPT_EXTENSIONS) as $file) {
            $content = SourceFile::read($file->getRealPath());
            if (null === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach ($this->extractBareKeys($content) as [$key, $offset, $hasFallback]) {
                // Built on first use: most extensions have no such access, and it parses every label file
                $definingFiles ??= $this->definingFiles($extensionKey, $extensionRoot);
                $line = StringUtility::lineFromByteOffset($content, $offset);
                foreach ($definingFiles[$key] ?? [$this->normalizer->normalize($key, null, $extensionKey)] as $reference) {
                    $occurrences[] = new ReferenceOccurrence($reference, $relativePath, $line, $hasFallback);
                }
            }
            foreach ($this->extractLabelsImports($content, $extensionKey, $extensionRoot, $relativePath) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * A bare key carries no file: the script gets it from whichever label file was
     * passed to `addInlineLanguageLabelFile()`. So it points at every file of the
     * extension that defines it.
     *
     * @return array<string, list<string>> key => fully qualified references
     */
    private function definingFiles(string $extensionKey, string $extensionRoot): array
    {
        $files = [];
        foreach ($this->keyCollector->collect($extensionKey, $extensionRoot) as $reference) {
            $files[substr($reference, (int) strrpos($reference, ':') + 1)][] = $reference;
        }

        return $files;
    }

    /**
     * @return iterable<array{0: string, 1: int, 2: bool}> key, offset, whether a fallback follows
     */
    private function extractBareKeys(string $content): iterable
    {
        foreach (self::BARE_KEY_PATTERNS as $pattern) {
            preg_match_all($pattern, $content, $matches, \PREG_OFFSET_CAPTURE);
            foreach ($matches[1] as $index => [$key, $offset]) {
                if (str_contains($key, 'LLL:EXT:')) {
                    continue;
                }
                [$fullMatch, $fullOffset] = $matches[0][$index];
                yield [$key, $offset, $this->hasInlineFallback($content, $fullOffset + strlen($fullMatch))];
            }
        }
    }

    /**
     * `import labels from '~labels/<domain>'` binds a domain; `labels.get('key')`
     * reads from it.
     *
     * @return iterable<ReferenceOccurrence>
     */
    private function extractLabelsImports(string $content, string $extensionKey, string $extensionRoot, string $relativePath): iterable
    {
        preg_match_all(self::LABELS_IMPORT_PATTERN, $content, $imports, \PREG_SET_ORDER);
        foreach ($imports as [, $binding, $domain]) {
            $pattern = sprintf('/(?<![\w$.])%s\.get\(\s*[\'"]([^\'"]+)[\'"]/', preg_quote($binding, '/'));
            preg_match_all($pattern, $content, $uses, \PREG_OFFSET_CAPTURE);
            foreach ($uses[1] as [$key, $offset]) {
                $reference = $this->domainResolver->resolveToLll($domain, $key, $extensionKey, $extensionRoot);
                if (null !== $reference) {
                    yield new ReferenceOccurrence($reference, $relativePath, StringUtility::lineFromByteOffset($content, $offset));
                }
            }
        }
    }

    /**
     * A `TYPO3.lang['x']` access immediately followed by a `||` or `??` operator
     * carries a hard-coded fallback (`TYPO3.lang['x'] || 'Cancel'`) — the JS
     * analog of Fluid's `default` argument — so it cannot fail at runtime.
     */
    private function hasInlineFallback(string $content, int $endOffset): bool
    {
        return 1 === preg_match('/^\s*(?:\|\||\?\?)/', substr($content, $endOffset, self::FALLBACK_LOOKAHEAD));
    }
}
