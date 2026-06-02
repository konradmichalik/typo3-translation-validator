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

namespace KonradMichalik\Typo3TranslationValidator\Resolver;

use function sprintf;

/**
 * ReferenceNormalizer.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ReferenceNormalizer
{
    private const DEFAULT_LANGUAGE_FILE = 'Resources/Private/Language/locallang.xlf';

    /**
     * @param string      $key                 e.g. `LLL:EXT:foo/.../bar.xlf:baz`, `error.required` or `MyExt:greeting`
     * @param string|null $extensionName       value of a Fluid `extensionName` attribute (camelCase allowed) or PHP `LocalizationUtility::translate($key, $ext)` argument
     * @param string      $currentExtensionKey extension key of the source being scanned — used for implicit-mode resolution
     */
    public function normalize(string $key, ?string $extensionName, string $currentExtensionKey): string
    {
        if (str_starts_with($key, 'LLL:EXT:')) {
            return $key;
        }

        $extensionKey = null !== $extensionName && '' !== $extensionName
            ? $this->camelToSnake($extensionName)
            : $currentExtensionKey;

        return sprintf('LLL:EXT:%s/%s:%s', $extensionKey, self::DEFAULT_LANGUAGE_FILE, $key);
    }

    /**
     * `MyExt` -> `my_ext`, `myExt` -> `my_ext`, leaves `my_ext` untouched.
     */
    private function camelToSnake(string $name): string
    {
        if (false === strpbrk($name, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ')) {
            return $name;
        }

        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $name);

        return strtolower($snake ?? $name);
    }
}
