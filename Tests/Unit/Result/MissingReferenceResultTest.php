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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Result;

use KonradMichalik\Typo3TranslationValidator\Result\{MissingReferenceResult, ReferenceOccurrence};
use PHPUnit\Framework\TestCase;

/**
 * MissingReferenceResultTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class MissingReferenceResultTest extends TestCase
{
    public function testKeyIsStoredCorrectly(): void
    {
        $result = new MissingReferenceResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:missing', []);

        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:missing', $result->key);
    }

    public function testEmptyOccurrencesIsAllowed(): void
    {
        $result = new MissingReferenceResult('key', []);

        self::assertSame([], $result->occurrences);
    }

    public function testOccurrencesAreStoredCorrectly(): void
    {
        $occurrences = [
            new ReferenceOccurrence('key', 'Classes/Demo.php', 42),
            new ReferenceOccurrence('key', 'Classes/Demo.php', 99),
        ];

        $result = new MissingReferenceResult('key', $occurrences);

        self::assertSame($occurrences, $result->occurrences);
        self::assertCount(2, $result->occurrences);
    }

}
