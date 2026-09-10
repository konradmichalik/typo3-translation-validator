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

namespace KonradMichalik\Typo3TranslationValidator\Service;

use KonradMichalik\Typo3TranslationValidator\Detector\{MissingReferenceDetector, OrphanDetector};
use KonradMichalik\Typo3TranslationValidator\Result\{OrphanReport, ReferenceOccurrence, ReportStats};
use KonradMichalik\Typo3TranslationValidator\Scanner\CompositeScanner;
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;

use function count;
use function strlen;

/**
 * OrphanReportBuilder.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class OrphanReportBuilder
{
    public function __construct(
        private DefinedKeyCollector $definedKeyCollector,
        private CompositeScanner $scanner,
        private OrphanDetector $orphanDetector,
        private MissingReferenceDetector $missingDetector,
        private ExtensionConfigLoader $configLoader,
    ) {}

    /**
     * Compare one extension's XLIFF catalog against the references its sources
     * actually contain.
     */
    public function build(string $extensionKey, string $extensionPath, bool $includeMissing): OrphanReport
    {
        $startNs = hrtime(true);

        $definedKeys = $this->definedKeyCollector->collect($extensionKey, $extensionPath);
        $occurrences = $this->scanner->scan($extensionKey, $extensionPath);
        $referencedKeys = array_values(array_unique(array_map(static fn (ReferenceOccurrence $occurrence): string => $occurrence->key, $occurrences)));
        $suppressions = $this->configLoader->loadSuppressions($extensionPath);

        $orphans = $this->orphanDetector->detect($definedKeys, $referencedKeys, $suppressions);
        $missing = $includeMissing
            ? $this->missingDetector->detect(
                $extensionKey,
                $definedKeys,
                $occurrences,
                $suppressions,
                $this->configLoader->loadIgnorePaths($extensionPath),
            )
            : [];

        return new OrphanReport(
            extensionKey: $extensionKey,
            totalDefined: count($definedKeys),
            totalReferenced: count($referencedKeys),
            orphans: $orphans,
            missingReferences: $missing,
            stats: new ReportStats(
                durationMs: (int) round((hrtime(true) - $startNs) / 1_000_000),
                xliffFileCount: $this->countDistinctXliffFiles($definedKeys),
                referenceSourceFileCount: $this->countDistinctSourceFiles($occurrences),
            ),
            pathPrefix: self::workspaceRelativePrefix($extensionPath),
        );
    }

    /**
     * GitHub Actions resolves annotation paths against the workspace root, not
     * against the scanned extension — so `packages/my_ext/` has to be prepended
     * for the annotation to attach to a file. Returns `''` when the extension
     * *is* the working directory or sits outside it (a globally installed
     * package), in which case an extension-relative path is the best available
     * answer.
     */
    private static function workspaceRelativePrefix(string $extensionPath): string
    {
        $workingDirectory = getcwd();
        if (false === $workingDirectory) {
            return '';
        }

        $real = realpath($extensionPath);
        $root = false !== $real ? $real : rtrim($extensionPath, '/');
        $workingDirectory = rtrim($workingDirectory, '/');

        if (!str_starts_with($root, $workingDirectory.'/')) {
            return '';
        }

        return substr($root, strlen($workingDirectory) + 1).'/';
    }

    /**
     * @param list<string> $definedKeys
     */
    private function countDistinctXliffFiles(array $definedKeys): int
    {
        $files = [];
        foreach ($definedKeys as $key) {
            [$file] = LllPath::split($key);
            if ('' !== $file) {
                $files[$file] = true;
            }
        }

        return count($files);
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     */
    private function countDistinctSourceFiles(array $occurrences): int
    {
        $files = [];
        foreach ($occurrences as $occurrence) {
            $files[$occurrence->file] = true;
        }

        return count($files);
    }
}
