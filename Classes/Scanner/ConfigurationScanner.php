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
use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence};
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;
use KonradMichalik\Typo3TranslationValidator\Utility\{SourceFile, StringUtility};
use Symfony\Component\Finder\Finder;

/**
 * ConfigurationScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConfigurationScanner extends AbstractScanner implements DynamicCandidateProviderInterface
{
    private const CONFIGURATION_DIR = 'Configuration';
    private const EXCLUDED_DIRS = ['TCA'];
    private const ROOT_PHP_FILES = ['ext_localconf.php', 'ext_tables.php'];
    private const BACKEND_MODULES_FILE = 'Configuration/Backend/Modules.php';
    private const MODULE_LABELS_PATTERN = '/[\'"]labels[\'"]\s*=>\s*([\'"])(.+?)\1/';
    private const WHOLE_LABEL_FILE_PATTERN = '#^LLL:EXT:[\w\-./]+\.(?:xlf|xliff)$#';

    /** The keys TYPO3's `BaseModule` reads from a module's label file or domain. */
    private const MODULE_FILE_KEYS = ['mlang_tabs_tab', 'mlang_labels_tabdescr', 'mlang_labels_tablabel'];
    private const MODULE_DOMAIN_KEYS = ['title', 'description', 'short_description'];

    public function __construct(
        private readonly AstTranslationExtractor $astExtractor,
        private readonly DomainResolver $domainResolver,
        private readonly ExtensionConfigLoader $configLoader = new ExtensionConfigLoader(),
        private readonly ClassConstantIndexFactory $constantIndexFactory = new ClassConstantIndexFactory(),
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $helperMethods = $this->configLoader->loadTranslationHelperMethods($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $occurrences = [];
        foreach ($this->collectFiles($extensionRoot) as $absolutePath) {
            foreach ($this->scanFile($absolutePath, $extensionRoot, $extensionKey, $helperMethods, $constants) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    public function scanDynamicCandidates(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $candidates = [];
        foreach ($this->collectFiles($extensionRoot) as $absolutePath) {
            foreach ($this->scanFileForDynamicCandidates($absolutePath, $extensionRoot, $extensionKey, $constants) as $candidate) {
                $candidates[] = $candidate;
            }
        }

        return $candidates;
    }

    /**
     * @return iterable<DynamicReferenceCandidate>
     */
    private function scanFileForDynamicCandidates(string $absolutePath, string $extensionRoot, string $extensionKey, ClassConstantIndex $constants): iterable
    {
        $content = SourceFile::read($absolutePath);
        if (null === $content) {
            return;
        }

        $relativePath = $this->relativePath($extensionRoot, $absolutePath);

        if (str_ends_with($absolutePath, '.yaml') || str_ends_with($absolutePath, '.yml')) {
            foreach (LllStringExtractor::extractDynamicPrefixesFromYaml($content) as [$prefix, $line]) {
                yield new DynamicReferenceCandidate($prefix, $relativePath, $line);
            }

            return;
        }

        foreach (LllStringExtractor::extractDynamicPrefixesFromPhpResolvingConcats($content, $extensionKey, $constants) as [$prefix, $line]) {
            yield new DynamicReferenceCandidate($prefix, $relativePath, $line);
        }
    }

    /**
     * @param list<string> $helperMethods
     *
     * @return iterable<ReferenceOccurrence>
     */
    private function scanFile(string $absolutePath, string $extensionRoot, string $extensionKey, array $helperMethods, ClassConstantIndex $constants): iterable
    {
        $content = SourceFile::read($absolutePath);
        if (null === $content) {
            return;
        }

        $relativePath = $this->relativePath($extensionRoot, $absolutePath);

        if (str_ends_with($absolutePath, '.yaml') || str_ends_with($absolutePath, '.yml')) {
            foreach (LllStringExtractor::extractFromYaml($content) as [$key, $line]) {
                yield new ReferenceOccurrence($key, $relativePath, $line);
            }

            return;
        }

        // PHP path: LLL literals via tokenizer (covers array configs like
        // Backend/Modules.php) including `'LLL:EXT:' . Configuration::EXT_KEY . '/…:key'`
        // concatenations common in DI config (Configuration/Services.php), plus
        // AST-based detection for translation helpers like `TranslateUtility::getLll('key')`.
        foreach (LllStringExtractor::extractFromPhpResolvingConcats($content, $extensionKey, $constants) as [$key, $line]) {
            yield new ReferenceOccurrence($key, $relativePath, $line);
        }
        if ([] !== $helperMethods) {
            yield from $this->astExtractor->extract($content, $absolutePath, $extensionKey, $relativePath, $helperMethods);
        }
        if (self::BACKEND_MODULES_FILE === $relativePath) {
            yield from $this->moduleLabelKeys($content, $extensionKey, $extensionRoot, $relativePath);
        }
    }

    /**
     * A module's `labels` names a whole label file or domain, from which TYPO3
     * reads a fixed set of keys. Emitted as references so they count as used, but
     * flagged like a fallback: a module needs only some of them, so an undefined
     * one is no missing reference.
     *
     * @return iterable<ReferenceOccurrence>
     */
    private function moduleLabelKeys(string $content, string $extensionKey, string $extensionRoot, string $relativePath): iterable
    {
        preg_match_all(self::MODULE_LABELS_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);

        foreach ($matches[2] as [$value, $offset]) {
            $line = StringUtility::lineFromByteOffset($content, $offset);
            if (1 === preg_match(self::WHOLE_LABEL_FILE_PATTERN, $value)) {
                foreach (self::MODULE_FILE_KEYS as $key) {
                    yield new ReferenceOccurrence($value.':'.$key, $relativePath, $line, true);
                }
                continue;
            }

            foreach (self::MODULE_DOMAIN_KEYS as $key) {
                $reference = $this->domainResolver->resolveToLll($value, $key, $extensionKey, $extensionRoot);
                if (null !== $reference) {
                    yield new ReferenceOccurrence($reference, $relativePath, $line, true);
                }
            }
        }
    }

    /**
     * @return iterable<string> absolute file paths
     */
    private function collectFiles(string $extensionRoot): iterable
    {
        $configDir = $extensionRoot.'/'.self::CONFIGURATION_DIR;
        if (is_dir($configDir)) {
            $finder = (new Finder())
                ->files()
                ->in($configDir)
                ->exclude(self::EXCLUDED_DIRS)
                ->ignoreDotFiles(true)
                ->ignoreVCS(true)
                ->sortByName()
                ->name(['*.php', '*.yaml', '*.yml']);

            foreach ($finder as $file) {
                yield $file->getRealPath();
            }
        }

        foreach (self::ROOT_PHP_FILES as $name) {
            $path = $extensionRoot.'/'.$name;
            if (is_file($path)) {
                yield $path;
            }
        }
    }
}
