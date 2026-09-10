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

use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, OrphanResult};
use PHPUnit\Framework\TestCase;

/**
 * OrphanResultTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class OrphanResultTest extends TestCase
{
    public function testKeyIsStoredCorrectly(): void
    {
        $result = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:orphan.key');

        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:orphan.key', $result->key);
    }

    public function testDynamicCandidatesDefaultToEmptyArray(): void
    {
        $result = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:orphan.key');

        self::assertSame([], $result->dynamicCandidates);
    }

    public function testDynamicCandidatesAreStoredCorrectly(): void
    {
        $candidate = new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42);

        $result = new OrphanResult(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.someKey',
            [$candidate],
        );

        self::assertSame([$candidate], $result->dynamicCandidates);
    }
}
