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

use KonradMichalik\Typo3TranslationValidator\Result\DynamicReferenceCandidate;
use PHPUnit\Framework\TestCase;

/**
 * DynamicReferenceCandidateTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DynamicReferenceCandidateTest extends TestCase
{
    public function testPropertiesAreStoredCorrectly(): void
    {
        $candidate = new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42);

        self::assertSame('history.record.', $candidate->staticPrefix);
        self::assertSame('Classes/Utility/DiffUtility.php', $candidate->file);
        self::assertSame(42, $candidate->line);
    }
}
