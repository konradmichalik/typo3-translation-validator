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

use KonradMichalik\Typo3TranslationValidator\Result\{MissingReferenceResult, ReferenceOccurrence};
use KonradMichalik\Typo3TranslationValidator\Utility\StringUtility;

use function sprintf;

/**
 * MissingReferenceDetector.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class MissingReferenceDetector
{
    /**
     * Matches `Resources/Private/{Templates,Partials,Layouts}/<PascalCaseDir>/...`,
     * capturing the immediate subdirectory. Used to detect template overrides for
     * other extensions (e.g. bootstrap-package's `Templates/IndexedSearch/...`
     * which inherit `indexed_search`'s rendering context at runtime).
     */
    private const TEMPLATE_OVERRIDE_PATH = '#^Resources/Private/(?:Templates|Partials|Layouts)/([A-Z][A-Za-z0-9]*)/#';

    public function __construct(
        private SuppressionMatcher $suppressionMatcher = new SuppressionMatcher(),
    ) {}

    /**
     * @param list<string>              $definedKeys  fully-qualified LLL paths from XLIFF source files
     * @param list<ReferenceOccurrence> $occurrences  references collected by scanners (with file + line)
     * @param list<string>              $suppressions glob patterns matched against the LLL key
     * @param list<string>              $ignorePaths  glob patterns matched against the relative file path
     *
     * @return list<MissingReferenceResult>
     */
    public function detect(
        string $extensionKey,
        array $definedKeys,
        array $occurrences,
        array $suppressions = [],
        array $ignorePaths = [],
    ): array {
        $defined = array_flip($definedKeys);
        $prefix = sprintf('LLL:EXT:%s/', $extensionKey);

        /** @var array<string, list<ReferenceOccurrence>> $byKey */
        $byKey = [];
        foreach ($occurrences as $occurrence) {
            if ($this->isReportable($occurrence, $extensionKey, $prefix, $defined, $suppressions, $ignorePaths)) {
                $byKey[$occurrence->key][] = $occurrence;
            }
        }

        // Stable output: report order must not depend on scan order, so that
        // CI logs and JSON payloads diff cleanly between runs and machines.
        ksort($byKey);

        $missing = [];
        foreach ($byKey as $key => $list) {
            $missing[] = new MissingReferenceResult($key, $list);
        }

        return $missing;
    }

    /**
     * A reference is a finding when it points into this extension at a key no
     * label file defines, unless something says it cannot fail at runtime or is
     * deliberately excluded: an explicit fallback (Fluid `default`), a
     * translate ViewHelper of another namespace, a suppressed key, a template
     * override for another extension, or an ignored path.
     *
     * @param array<string, int> $defined
     * @param list<string>       $suppressions
     * @param list<string>       $ignorePaths
     */
    private function isReportable(
        ReferenceOccurrence $occurrence,
        string $extensionKey,
        string $prefix,
        array $defined,
        array $suppressions,
        array $ignorePaths,
    ): bool {
        return str_starts_with($occurrence->key, $prefix)
            && !isset($defined[$occurrence->key])
            && !$occurrence->hasDefault
            && !$occurrence->foreignViewHelper
            && !$this->suppressionMatcher->matches($occurrence->key, $suppressions)
            && !$this->isLikelyCrossExtensionTemplateOverride($occurrence->file, $extensionKey)
            && !self::matchesAnyPath($occurrence->file, $ignorePaths);
    }

    /**
     * @param list<string> $patterns fnmatch-style globs; `*` matches across `/`
     *                               so users don't need to write `**` explicitly
     */
    private static function matchesAnyPath(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ('' === $pattern) {
                continue;
            }
            // Treat `**` as a synonym for `*` — fnmatch without FNM_PATHNAME
            // already matches across slashes, but accepting the conventional
            // double-star avoids surprises for users coming from gitignore/rg.
            if (fnmatch(str_replace('**', '*', $pattern), $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Heuristic: templates organised under
     * `Resources/Private/{Templates,Partials,Layouts}/<MultiWordPascalCaseDir>/`
     * are commonly Fluid template overrides for another extension (e.g.
     * bootstrap-package shipping `Templates/IndexedSearch/` overrides for
     * `indexed_search`). At runtime Fluid resolves bare keys against the
     * rendering context's extension, not the file owner — so reporting them
     * here would produce false positives.
     *
     * Only multi-word PascalCase dirs (i.e. snake_case with at least one
     * underscore) trigger the suppression. Single-word dirs (`Module`,
     * `Form`, `Mail`) are ambiguous controller names and must continue to
     * report typos against the current extension.
     */
    private function isLikelyCrossExtensionTemplateOverride(string $file, string $currentExtensionKey): bool
    {
        if (1 !== preg_match(self::TEMPLATE_OVERRIDE_PATH, $file, $matches)) {
            return false;
        }
        $candidate = StringUtility::pascalToSnake($matches[1]);
        if (!str_contains($candidate, '_')) {
            return false;
        }

        return $candidate !== $currentExtensionKey;
    }
}
