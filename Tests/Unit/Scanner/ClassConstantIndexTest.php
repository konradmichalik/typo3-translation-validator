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

use KonradMichalik\Typo3TranslationValidator\Scanner\ClassConstantIndex;
use PHPUnit\Framework\TestCase;

/**
 * ClassConstantIndexTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ClassConstantIndexTest extends TestCase
{
    public function testCollectsStringClassConstantByShortName(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php namespace In2code\\Powermail\\Domain\\Model; class Answer { public const TABLE_NAME = 'tx_powermail_domain_model_answer'; }");

        self::assertSame('tx_powermail_domain_model_answer', $index->lookup('Answer', 'TABLE_NAME'));
    }

    public function testReturnsNullForUnknownConstant(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Answer { public const TABLE_NAME = 'x'; }");

        self::assertNull($index->lookup('Answer', 'MISSING'));
    }

    public function testReturnsNullForUnknownClass(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Answer { public const TABLE_NAME = 'x'; }");

        self::assertNull($index->lookup('Field', 'TABLE_NAME'));
    }

    public function testIgnoresNonStringConstantValues(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource('<?php class Demo { public const COUNT = 5; public const COMPUTED = self::COUNT; }');

        self::assertNull($index->lookup('Demo', 'COUNT'));
        self::assertNull($index->lookup('Demo', 'COMPUTED'));
    }

    public function testCollectsConstantsFromMultipleClassesAndSources(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Answer { public const TABLE_NAME = 'tx_answer'; }");
        $index->addSource("<?php class Field { public const TABLE_NAME = 'tx_field'; }");

        self::assertSame('tx_answer', $index->lookup('Answer', 'TABLE_NAME'));
        self::assertSame('tx_field', $index->lookup('Field', 'TABLE_NAME'));
    }

    public function testIsEmptyReflectsCollectedState(): void
    {
        $index = new ClassConstantIndex();
        self::assertTrue($index->isEmpty());

        $index->addSource("<?php class Answer { public const TABLE_NAME = 'x'; }");
        self::assertFalse($index->isEmpty());
    }

    public function testIgnoresUnparseablePhpQuietly(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource('<?php class Broken { const ');

        self::assertTrue($index->isEmpty());
    }

    public function testCollectsStaticPropertyStringDefault(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class AddAutocompleteTokens { public static string \$LLL = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.'; }");

        self::assertSame(
            'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.',
            $index->lookupStaticProperty('AddAutocompleteTokens', 'LLL'),
        );
    }

    public function testDoesNotIndexNonStaticProperty(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { public string \$lll = 'x'; }");

        self::assertNull($index->lookupStaticProperty('Demo', 'lll'));
    }

    public function testReturnsNullForUnknownStaticProperty(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { public static string \$LLL = 'x'; }");

        self::assertNull($index->lookupStaticProperty('Demo', 'MISSING'));
        self::assertNull($index->lookupStaticProperty('Other', 'LLL'));
    }

    public function testStaticPropertyAndConstantDoNotCollide(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { public const LLL = 'const-value'; public static string \$LLL = 'prop-value'; }");

        self::assertSame('const-value', $index->lookup('Demo', 'LLL'));
        self::assertSame('prop-value', $index->lookupStaticProperty('Demo', 'LLL'));
    }
}
