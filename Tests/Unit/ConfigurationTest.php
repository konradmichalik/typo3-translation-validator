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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit;

use KonradMichalik\Typo3TranslationValidator\Configuration;
use PHPUnit\Framework\TestCase;

/**
 * ConfigurationTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConfigurationTest extends TestCase
{
    public function testExtensionKeyConstant(): void
    {
        self::assertSame('typo3_translation_validator', Configuration::EXT_KEY);
    }

    public function testExtensionNameConstant(): void
    {
        self::assertSame('Typo3TranslationValidator', Configuration::EXT_NAME);
    }
}
