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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Detector;

use KonradMichalik\Typo3TranslationValidator\Detector\DynamicCandidateMatcher;
use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, OrphanResult};
use PHPUnit\Framework\TestCase;

/**
 * DynamicCandidateMatcherTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DynamicCandidateMatcherTest extends TestCase
{
    private DynamicCandidateMatcher $matcher;

    protected function setUp(): void
    {
        $this->matcher = new DynamicCandidateMatcher();
    }

    public function testReturnsEmptyListWhenGivenNoOrphans(): void
    {
        self::assertSame([], $this->matcher->annotate([], []));
    }

    public function testReturnsOrphansUnchangedWhenNoCandidatesAreGiven(): void
    {
        $orphans = [new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title')];

        self::assertSame($orphans, $this->matcher->annotate($orphans, []));
    }

    public function testAnnotatesOrphanWhoseKeySharesTheCandidatePrefix(): void
    {
        $orphan = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.someKey');
        $candidate = new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42);

        $annotated = $this->matcher->annotate([$orphan], [$candidate]);

        self::assertCount(1, $annotated);
        self::assertSame([$candidate], $annotated[0]->dynamicCandidates);
        self::assertSame($orphan->key, $annotated[0]->key);
    }

    public function testLeavesOrphanUnannotatedWhenPrefixDoesNotMatch(): void
    {
        $orphan = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title');
        $candidate = new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42);

        $annotated = $this->matcher->annotate([$orphan], [$candidate]);

        self::assertSame([], $annotated[0]->dynamicCandidates);
    }

    public function testOneCandidateCanAnnotateMultipleOrphans(): void
    {
        $orphanA = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:timeAgo.days');
        $orphanB = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:timeAgo.hours');
        $candidate = new DynamicReferenceCandidate('timeAgo.', 'Classes/Utility/DiffUtility.php', 10);

        $annotated = $this->matcher->annotate([$orphanA, $orphanB], [$candidate]);

        self::assertSame([$candidate], $annotated[0]->dynamicCandidates);
        self::assertSame([$candidate], $annotated[1]->dynamicCandidates);
    }

    public function testMultipleCandidatesCanAnnotateTheSameOrphan(): void
    {
        $orphan = new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.set');
        $candidateA = new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42);
        $candidateB = new DynamicReferenceCandidate('history.', 'Classes/Utility/DiffUtility.php', 50);

        $annotated = $this->matcher->annotate([$orphan], [$candidateA, $candidateB]);

        self::assertSame([$candidateA, $candidateB], $annotated[0]->dynamicCandidates);
    }
}
