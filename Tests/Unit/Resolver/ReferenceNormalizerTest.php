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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Resolver;

use KonradMichalik\Typo3TranslationValidator\Resolver\ReferenceNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * ReferenceNormalizerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ReferenceNormalizerTest extends TestCase
{
    private ReferenceNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new ReferenceNormalizer();
    }

    public function testFullLllReferenceIsPassedThroughUnchanged(): void
    {
        $reference = 'LLL:EXT:foo/Resources/Private/Language/locallang.xlf:bar';

        self::assertSame($reference, $this->normalizer->normalize($reference, null, 'my_ext'));
    }

    public function testImplicitKeyIsResolvedAgainstCurrentExtension(): void
    {
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:button.submit',
            $this->normalizer->normalize('button.submit', null, 'my_ext'),
        );
    }

    public function testExtensionNameOverridesCurrentExtension(): void
    {
        self::assertSame(
            'LLL:EXT:other_ext/Resources/Private/Language/locallang.xlf:error.required',
            $this->normalizer->normalize('error.required', 'other_ext', 'my_ext'),
        );
    }

    public function testCamelCaseExtensionNameIsConvertedToSnakeCase(): void
    {
        self::assertSame(
            'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:label',
            $this->normalizer->normalize('label', 'MyExtension', 'unrelated_ext'),
        );
    }

    public function testEmptyExtensionNameFallsBackToCurrentExtension(): void
    {
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:label',
            $this->normalizer->normalize('label', '', 'my_ext'),
        );
    }
}
