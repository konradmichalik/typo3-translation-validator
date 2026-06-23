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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Exception;

use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ExtensionNotFoundExceptionTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ExtensionNotFoundExceptionTest extends TestCase
{
    public function testExtendsRuntimeException(): void
    {
        $exception = new ExtensionNotFoundException('Extension "foo" is not installed or not loaded.', 7613080032);

        self::assertInstanceOf(RuntimeException::class, $exception);
    }

    public function testMessageAndCodeAreStored(): void
    {
        $exception = new ExtensionNotFoundException('Extension "my_ext" is not installed or not loaded.', 7613080032);

        self::assertSame('Extension "my_ext" is not installed or not loaded.', $exception->getMessage());
        self::assertSame(7613080032, $exception->getCode());
    }

    public function testIsThrowable(): void
    {
        $this->expectException(ExtensionNotFoundException::class);
        $this->expectExceptionMessage('Extension "bar" is not installed or not loaded.');

        throw new ExtensionNotFoundException('Extension "bar" is not installed or not loaded.', 0);
    }
}
