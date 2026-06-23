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

use Symfony\Component\Yaml\Yaml;

use function is_array;
use function is_string;

/**
 * ExtensionConfigLoader.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ExtensionConfigLoader
{
    private const RELATIVE_PATH = 'Configuration/TranslationValidator.yaml';

    /**
     * @return array<string, mixed>
     */
    public function load(string $extensionPath): array
    {
        $configFile = rtrim($extensionPath, '/').'/'.self::RELATIVE_PATH;
        if (!is_file($configFile)) {
            return [];
        }

        $parsed = Yaml::parseFile($configFile);

        return is_array($parsed) ? $parsed : [];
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
