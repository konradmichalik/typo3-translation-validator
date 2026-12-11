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

namespace KonradMichalik\Typo3TranslationValidator\Detector;

use KonradMichalik\Typo3TranslationValidator\Result\{OrphanResult, ReferenceOccurrence};
use KonradMichalik\Typo3TranslationValidator\Utility\{LllPath, SourceFile};
use Symfony\Component\Finder\Finder;

use function is_array;
use function strlen;

/**
 * LiteralHintMatcher.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class LiteralHintMatcher
{
    private const DIRECTORIES = ['Classes', 'Configuration'];
    private const ROOT_FILE_PATTERN = 'ext_*.php';

    /**
     * Attach every plain PHP string literal that equals an orphan's bare key.
     * Such a key often travels as a literal before it reaches a translation
     * call (`$messageKey = 'event.message.ok'`), which no scanner resolves, so
     * the orphan is only possibly unused. Uses the native tokenizer: orphans
     * are few and a second AST pass would dominate the run time.
     *
     * @param list<OrphanResult> $orphans
     *
     * @return list<OrphanResult>
     */
    public function annotate(array $orphans, string $extensionPath): array
    {
        $wanted = [];
        foreach ($orphans as $orphan) {
            $shortKey = LllPath::shortKey($orphan->key);
            if (null !== $shortKey) {
                $wanted[$shortKey] = true;
            }
        }
        if ([] === $wanted) {
            return $orphans;
        }

        $literals = $this->collectLiterals($extensionPath, $wanted);
        if ([] === $literals) {
            return $orphans;
        }

        return array_map(static function (OrphanResult $orphan) use ($literals): OrphanResult {
            $shortKey = LllPath::shortKey($orphan->key);
            if (null === $shortKey || !isset($literals[$shortKey])) {
                return $orphan;
            }

            return new OrphanResult($orphan->key, $orphan->dynamicCandidates, $literals[$shortKey]);
        }, $orphans);
    }

    /**
     * @param array<string, true> $wanted
     *
     * @return array<string, list<ReferenceOccurrence>> bare key => literal occurrences
     */
    private function collectLiterals(string $extensionPath, array $wanted): array
    {
        $root = realpath($extensionPath);
        $root = false !== $root ? $root : rtrim($extensionPath, '/');

        $found = [];
        foreach ($this->phpFiles($root) as $absolutePath) {
            $content = SourceFile::read($absolutePath);
            if (null === $content) {
                continue;
            }
            $relativePath = ltrim(substr($absolutePath, strlen($root)), '/');

            foreach ($this->stringLiterals($content) as [$value, $line]) {
                if (isset($wanted[$value])) {
                    $found[$value][] = new ReferenceOccurrence($value, $relativePath, $line);
                }
            }
        }

        return $found;
    }

    /**
     * @return iterable<array{0: string, 1: int}> unquoted value and line of each plain string literal
     */
    private function stringLiterals(string $content): iterable
    {
        foreach (token_get_all($content) as $token) {
            if (is_array($token) && \T_CONSTANT_ENCAPSED_STRING === $token[0]) {
                yield [substr($token[1], 1, -1), $token[2]];
            }
        }
    }

    /**
     * @return iterable<string> absolute paths
     */
    private function phpFiles(string $root): iterable
    {
        $directories = array_filter(array_map(static fn (string $directory): string => $root.'/'.$directory, self::DIRECTORIES), 'is_dir');
        if ([] !== $directories) {
            foreach ((new Finder())->files()->in($directories)->name('*.php')->ignoreDotFiles(true)->ignoreVCS(true)->sortByName() as $file) {
                yield $file->getPathname();
            }
        }

        $entryFiles = glob($root.'/'.self::ROOT_FILE_PATTERN) ?: [];
        sort($entryFiles);
        yield from $entryFiles;
    }
}
