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

use KonradMichalik\Typo3TranslationValidator\Utility\StringUtility;
use PhpParser\{Error, NodeTraverser, ParserFactory};

use function is_array;
use function strlen;

/**
 * LllStringExtractor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllStringExtractor
{
    private const LLL_PREFIX = 'LLL:EXT:';
    private const YAML_PATTERN = '/(LLL:EXT:[^\s\'"#]+)/';

    /**
     * Anchored on the `…<file>.xlf:<key>` shape so the match terminates at the
     * first character that cannot belong to a reference (quote, ``<``, ``)``,
     * whitespace, …). Works uniformly across TypoScript, XML/FlexForm, JS and
     * JSON without needing format-specific delimiter handling. Whole-file
     * references (no ``:key`` suffix) are intentionally not matched.
     */
    private const REFERENCE_PATTERN = '#LLL:EXT:[\w\-./]+\.(?:xlf|xliff):[\w.\-]+#';

    private function __construct() {}

    /**
     * Yield `[$lllString, $line]` pairs found inside `T_CONSTANT_ENCAPSED_STRING`
     * tokens of the given PHP source. Comments are skipped natively by the
     * tokenizer.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractFromPhp(string $content): iterable
    {
        foreach (token_get_all($content) as $token) {
            if (!is_array($token) || \T_CONSTANT_ENCAPSED_STRING !== $token[0]) {
                continue;
            }
            $value = self::unquotePhpString($token[1]);
            if (null === $value || !str_starts_with($value, self::LLL_PREFIX)) {
                continue;
            }
            if (self::isConcatArtifact($value)) {
                continue;
            }
            yield [$value, $token[2]];
        }
    }

    /**
     * Like {@see extractFromPhp()} but additionally resolves the classic TCA
     * pattern where a prefix lives in a file-scope variable:
     *
     *     $ll = 'LLL:EXT:my_ext/.../locallang_db.xlf:';
     *     'title' => $ll . 'tx_demo';
     *
     * Returns the resolved literal `LLL:EXT:my_ext/.../locallang_db.xlf:tx_demo`
     * with the line number of the concat expression (not the assignment).
     *
     * Falls back to a quiet empty iterable for unparseable PHP — callers may
     * pair this with {@see extractFromPhp()} as a tokenizer-based safety net.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractFromPhpResolvingConcats(string $content, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): iterable
    {
        try {
            $ast = (new ParserFactory())->createForHostVersion()->parse($content);
        } catch (Error) {
            return;
        }

        if (null === $ast) {
            return;
        }

        $visitor = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        foreach ($visitor->getCandidates() as [$value, $line]) {
            if (!str_starts_with($value, self::LLL_PREFIX) || self::isConcatArtifact($value)) {
                continue;
            }
            yield [$value, $line];
        }
    }

    /**
     * Like {@see extractFromPhpResolvingConcats()} but yields the *discarded*
     * side instead: candidates that started as a valid `LLL:EXT:…xlf:` value
     * but ended in a dangling `.` — i.e. a static prefix a runtime variable
     * was meant to complete (`'history.record.' . $actiontype`). Whole-file
     * references (no key at all) are not dynamic prefixes and are not yielded.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractDynamicPrefixesFromPhpResolvingConcats(string $content, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): iterable
    {
        try {
            $ast = (new ParserFactory())->createForHostVersion()->parse($content);
        } catch (Error) {
            return;
        }

        if (null === $ast) {
            return;
        }

        $visitor = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        foreach ($visitor->getCandidates() as [$value, $line]) {
            $prefix = self::dynamicPrefix($value);
            if (null !== $prefix) {
                yield [$prefix, $line];
            }
        }
    }

    /**
     * Yield `[$lllString, $line]` pairs found in a raw YAML source. Comments
     * (`# ...`) are stripped before matching so commented-out references stay
     * out of the report.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractFromYaml(string $content): iterable
    {
        $stripped = self::stripYamlComments($content);
        preg_match_all(self::YAML_PATTERN, $stripped, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-falsy-string, 1: int<-1, max>}> $captures */
        $captures = $matches[1];
        foreach ($captures as [$value, $offset]) {
            if (self::isConcatArtifact($value)) {
                continue;
            }
            yield [$value, StringUtility::lineFromByteOffset($stripped, $offset)];
        }
    }

    /**
     * Like {@see extractFromYaml()} but yields the discarded dangling-prefix
     * side — see {@see extractDynamicPrefixesFromPhpResolvingConcats()}.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractDynamicPrefixesFromYaml(string $content): iterable
    {
        $stripped = self::stripYamlComments($content);
        preg_match_all(self::YAML_PATTERN, $stripped, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-falsy-string, 1: int<-1, max>}> $captures */
        $captures = $matches[1];
        foreach ($captures as [$value, $offset]) {
            $prefix = self::dynamicPrefix($value);
            if (null !== $prefix) {
                yield [$prefix, StringUtility::lineFromByteOffset($stripped, $offset)];
            }
        }
    }

    /**
     * Yield `[$lllString, $line]` pairs found in arbitrary text content
     * (TypoScript, FlexForm XML, JavaScript, JSON …). Only keyed references
     * matching {@see REFERENCE_PATTERN} are returned.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractReferences(string $content): iterable
    {
        preg_match_all(self::REFERENCE_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-falsy-string, 1: int<-1, max>}> $captures */
        $captures = $matches[0];
        foreach ($captures as [$value, $offset]) {
            yield [$value, StringUtility::lineFromByteOffset($content, $offset)];
        }
    }

    private static function isConcatArtifact(string $value): bool
    {
        $keyPart = self::keyPartAfterFile($value);

        // A valid per-key reference has the form `LLL:EXT:<path>.xlf:<key>`.
        // Anything without a key after `.xlf`/`.xliff` is either a whole-file
        // reference (e.g. backend module `labels`) or a string-concat artefact —
        // both irrelevant to missing-reference detection.
        if (null === $keyPart) {
            return true;
        }

        return str_ends_with($keyPart, '.');
    }

    /**
     * The static prefix of a concat-artifact value that ends in a dangling
     * `.` — i.e. a key a runtime variable was meant to complete. Returns
     * `null` for whole-file references (no key at all) and for complete,
     * resolvable values.
     */
    private static function dynamicPrefix(string $value): ?string
    {
        $keyPart = self::keyPartAfterFile($value);
        if (null === $keyPart || !str_ends_with($keyPart, '.')) {
            return null;
        }

        return $keyPart;
    }

    /**
     * The portion of an `LLL:EXT:…` value after `.xlf:`/`.xliff:`, or `null`
     * when the value has no such key suffix at all (whole-file reference).
     */
    private static function keyPartAfterFile(string $value): ?string
    {
        if (1 !== preg_match('/\.(?:xlf|xliff):(.+)$/', $value, $matches)) {
            return null;
        }

        return $matches[1];
    }

    private static function unquotePhpString(string $raw): ?string
    {
        if (strlen($raw) < 2) {
            return null;
        }
        $quote = $raw[0];
        $inner = substr($raw, 1, -1);

        return match ($quote) {
            "'" => str_replace(['\\\\', "\\'"], ['\\', "'"], $inner),
            '"' => stripcslashes($inner),
            default => null,
        };
    }

    /**
     * Replace `#`-comment runs with spaces (preserving newlines, so line
     * numbers stay stable) so the regex does not pick up commented-out
     * references.
     */
    private static function stripYamlComments(string $content): string
    {
        return preg_replace_callback(
            '/#[^\n]*/',
            static fn (array $match): string => str_repeat(' ', strlen($match[0])),
            $content,
        ) ?? $content;
    }
}
