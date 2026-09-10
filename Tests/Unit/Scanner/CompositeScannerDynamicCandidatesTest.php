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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Scanner;

use KonradMichalik\Typo3TranslationValidator\Result\DynamicReferenceCandidate;
use KonradMichalik\Typo3TranslationValidator\Scanner\{CompositeScanner, DynamicCandidateProviderInterface, ScannerInterface};
use PHPUnit\Framework\TestCase;

/**
 * CompositeScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class CompositeScannerDynamicCandidatesTest extends TestCase
{
    public function testReturnsEmptyArrayWhenNoScannersAreRegistered(): void
    {
        $composite = new CompositeScanner([]);

        self::assertSame([], $composite->scanDynamicCandidates('my_ext', '/tmp/my_ext'));
    }

    public function testIgnoresScannersNotImplementingTheProviderInterface(): void
    {
        $plain = $this->createMock(ScannerInterface::class);
        $plain->method('scan')->willReturn([]);

        $composite = new CompositeScanner([$plain]);

        self::assertSame([], $composite->scanDynamicCandidates('my_ext', '/tmp/my_ext'));
    }

    public function testMergesDynamicCandidatesFromProvidingScanners(): void
    {
        $candidateA = new DynamicReferenceCandidate('history.record.', 'a.php', 4);
        $candidateB = new DynamicReferenceCandidate('timeAgo.', 'b.php', 7);

        $composite = new CompositeScanner([
            $this->stubProvider([$candidateA]),
            $this->stubProvider([$candidateB]),
        ]);

        self::assertSame(
            [$candidateA, $candidateB],
            $composite->scanDynamicCandidates('my_ext', '/tmp/my_ext'),
        );
    }

    /**
     * @param list<DynamicReferenceCandidate> $candidates
     */
    private function stubProvider(array $candidates): ScannerInterface&DynamicCandidateProviderInterface
    {
        $provider = $this->createMock(CombinedScannerFixture::class);
        $provider->method('scan')->willReturn([]);
        $provider->method('scanDynamicCandidates')->willReturn($candidates);

        return $provider;
    }
}

/**
 * CombinedScannerFixture.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
interface CombinedScannerFixture extends ScannerInterface, DynamicCandidateProviderInterface {}
