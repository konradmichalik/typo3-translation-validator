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

use Psr\Log\{LoggerInterface, NullLogger};
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function is_array;
use function is_string;
use function sprintf;

/**
 * ExtensionConfigLoader.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ExtensionConfigLoader
{
    private const RELATIVE_PATH = 'Configuration/TranslationValidator.yaml';

    /**
     * A hand-written settings file is a few kilobytes. The cap keeps a
     * malformed or alias-bombed file from exhausting the memory limit, which
     * would kill the whole `--vendor` sweep uncatchably.
     */
    private const MAX_FILE_SIZE = 65536;

    /**
     * Parsed once per file state: a run asks for several settings of the same
     * extension. Keyed by path, validated by modification time and size so a
     * file rewritten between two calls is read again.
     *
     * @var array<string, array{signature: string, data: array<string, mixed>}>
     */
    private array $cache = [];

    public function __construct(
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    /**
     * Returns an empty configuration for anything unusable, so one broken file
     * in one extension cannot abort a run across many.
     *
     * @return array<string, mixed>
     */
    public function load(string $extensionPath): array
    {
        $configFile = rtrim($extensionPath, '/').'/'.self::RELATIVE_PATH;
        // The signature below relies on fresh stat data: a file rewritten earlier
        // in the same process would otherwise still report its old size and mtime.
        clearstatcache(true, $configFile);
        if (!is_file($configFile)) {
            return [];
        }

        $size = filesize($configFile);
        $signature = filemtime($configFile).':'.$size;
        if (($this->cache[$configFile]['signature'] ?? null) === $signature) {
            return $this->cache[$configFile]['data'];
        }

        $data = $this->parse($configFile, $size);
        $this->cache[$configFile] = ['signature' => $signature, 'data' => $data];

        return $data;
    }

    /**
     * @return list<string>
     */
    public function loadSuppressions(string $extensionPath): array
    {
        return $this->loadStringList($extensionPath, 'orphans', 'suppressions');
    }

    /**
     * @return list<string> method names PhpScanner should treat as translation helpers
     */
    public function loadTranslationHelperMethods(string $extensionPath): array
    {
        return $this->loadStringList($extensionPath, 'orphans', 'translationHelperMethods');
    }

    /**
     * @return list<string> glob patterns matched against the relative file path of
     *                      each occurrence; matching paths are dropped from the
     *                      missing-reference report
     */
    public function loadIgnorePaths(string $extensionPath): array
    {
        return $this->loadStringList($extensionPath, 'orphans', 'ignorePaths');
    }

    /**
     * @return string|null relative path (to the extension root) of the baseline file, when configured
     */
    public function loadBaselinePath(string $extensionPath): ?string
    {
        $sectionData = $this->load($extensionPath)['orphans'] ?? null;
        if (!is_array($sectionData)) {
            return null;
        }

        $value = $sectionData['baseline'] ?? null;

        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(string $configFile, int|false $size): array
    {
        if (false !== $size && $size > self::MAX_FILE_SIZE) {
            $this->logger->warning(sprintf('Ignoring %s: larger than %d bytes.', $configFile, self::MAX_FILE_SIZE));

            return [];
        }

        try {
            $parsed = Yaml::parseFile($configFile);
        } catch (ParseException $exception) {
            $this->logger->warning(sprintf('Ignoring unparsable %s: %s', $configFile, $exception->getMessage()));

            return [];
        }

        return is_array($parsed) ? $parsed : [];
    }

    /**
     * @return list<string>
     */
    private function loadStringList(string $extensionPath, string $section, string $key): array
    {
        $sectionData = $this->load($extensionPath)[$section] ?? null;
        if (!is_array($sectionData)) {
            return [];
        }

        $values = $sectionData[$key] ?? null;
        if (!is_array($values)) {
            return [];
        }

        $result = [];
        foreach ($values as $value) {
            if (is_string($value) && '' !== $value) {
                $result[] = $value;
            }
        }

        return $result;
    }
}
