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

use KonradMichalik\Typo3TranslationValidator\Result\Baseline;
use PHPUnit\Framework\TestCase;

/**
 * BaselineTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class BaselineTest extends TestCase
{
    public function testEmptyBaselineReportsItselfAsEmpty(): void
    {
        self::assertTrue((new Baseline())->isEmpty());
    }

    public function testBaselineWithEntriesIsNotEmpty(): void
    {
        $baseline = new Baseline(['LLL:EXT:my_ext/.../locallang.xlf:a'], []);

        self::assertFalse($baseline->isEmpty());
    }

    public function testContainsOrphanMatchesExactKey(): void
    {
        $baseline = new Baseline(['LLL:EXT:my_ext/.../locallang.xlf:a'], []);

        self::assertTrue($baseline->containsOrphan('LLL:EXT:my_ext/.../locallang.xlf:a'));
        self::assertFalse($baseline->containsOrphan('LLL:EXT:my_ext/.../locallang.xlf:b'));
    }

    public function testContainsMissingReferenceMatchesKeyAndFileTogether(): void
    {
        $baseline = new Baseline([], [
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Controller/FooController.php'],
        ]);

        self::assertTrue($baseline->containsMissingReference(
            'LLL:EXT:my_ext/.../locallang.xlf:typo',
            'Classes/Controller/FooController.php',
        ));
    }

    public function testContainsMissingReferenceIsScopedToTheRecordedFile(): void
    {
        $baseline = new Baseline([], [
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Controller/FooController.php'],
        ]);

        self::assertFalse($baseline->containsMissingReference(
            'LLL:EXT:my_ext/.../locallang.xlf:typo',
            'Classes/Controller/BarController.php',
        ));
    }
}
