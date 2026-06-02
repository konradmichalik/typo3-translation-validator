<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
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
        $patterns = $this->load($extensionPath)['suppressions'] ?? null;
        if (!is_array($patterns)) {
            return [];
        }

        $result = [];
        foreach ($patterns as $pattern) {
            if (is_string($pattern) && '' !== $pattern) {
                $result[] = $pattern;
            }
        }

        return $result;
    }
}
