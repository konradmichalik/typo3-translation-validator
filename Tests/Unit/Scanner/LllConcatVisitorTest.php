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

use KonradMichalik\Typo3TranslationValidator\Scanner\{ClassConstantIndex, LllConcatVisitor};
use PhpParser\{NodeTraverser, ParserFactory};
use PHPUnit\Framework\TestCase;

/**
 * LllConcatVisitorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllConcatVisitorTest extends TestCase
{
    public function testCollectsDirectLllLiteral(): void
    {
        $php = "<?php \$x = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key';";

        $candidates = $this->getCandidates($php);

        self::assertCount(1, $candidates);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key', $candidates[0][0]);
    }

    public function testIgnoresNonLllStrings(): void
    {
        $php = "<?php \$x = 'some.other.string'; \$y = 'input'; \$z = 'select';";

        $candidates = $this->getCandidates($php);

        self::assertSame([], $candidates);
    }

    public function testResolvesSimpleStringConcatenation(): void
    {
        $php = "<?php \$x = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf' . ':greeting';";

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $keys);
    }

    public function testResolvesThreePartConcatenation(): void
    {
        $php = "<?php \$x = 'LLL:EXT:' . 'my_ext/Resources/Private/Language/locallang.xlf' . ':greeting';";

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $keys);
    }

    public function testResolvesVariableInConcatenation(): void
    {
        $php = <<<'PHP'
<?php
$prefix = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
$key = $prefix . 'greeting';
PHP;

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $keys);
    }

    public function testResolvesExtensionKeySubstitutionForClassConstant(): void
    {
        $php = "<?php \$x = 'LLL:EXT:' . self::EXT_KEY . '/Resources/Private/Language/locallang.xlf:key';";

        $candidates = $this->getCandidates($php, 'my_ext');

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key', $keys);
    }

    public function testDoesNotResolveUnresolvableConcatenationWithoutExtKey(): void
    {
        $php = "<?php \$x = 'LLL:EXT:' . self::EXT_KEY . '/Resources/Private/Language/locallang.xlf:key';";

        $candidates = $this->getCandidates($php, null);

        $keys = array_column($candidates, 0);
        self::assertNotContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key', $keys);
    }

    public function testAmbiguousVariableIsNotResolvedInConcat(): void
    {
        $php = <<<'PHP'
<?php
$suffix = 'greeting';
$suffix = 'farewell';
$x = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:' . $suffix;
PHP;

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertNotContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $keys);
        self::assertNotContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:farewell', $keys);
    }

    public function testConcatNotStartingWithLllPrefixIsIgnored(): void
    {
        $php = "<?php \$x = 'some_prefix_' . 'value';";

        $candidates = $this->getCandidates($php);

        self::assertSame([], $candidates);
    }

    public function testReportsLineNumbers(): void
    {
        $php = <<<'PHP'
<?php
$x = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key';
PHP;

        $candidates = $this->getCandidates($php);

        self::assertCount(1, $candidates);
        self::assertSame(2, $candidates[0][1]);
    }

    public function testMultipleLiteralsAreCollected(): void
    {
        $php = <<<'PHP'
<?php
$a = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key_a';
$b = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key_b';
PHP;

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key_a', $keys);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key_b', $keys);
    }

    public function testVariableAssignedOnceIsReusable(): void
    {
        $php = <<<'PHP'
<?php
$suffix = 'greeting';
$a = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:' . $suffix;
$b = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:' . $suffix;
PHP;

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $keys);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:greeting', $keys);
    }

    public function testResolvesExplicitClassConstantFromIndexInConcatenation(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Field { public const TABLE_NAME = 'tx_powermail_domain_model_field'; }");
        $php = "<?php \$x = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:' . Field::TABLE_NAME . '.autocomplete_token';";

        $candidates = $this->getCandidates($php, null, $index);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:tx_powermail_domain_model_field.autocomplete_token', $keys);
    }

    public function testClassConstantInKeySlotIsDroppedWithoutIndex(): void
    {
        $php = "<?php \$x = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:' . Field::TABLE_NAME . '.autocomplete_token';";

        $candidates = $this->getCandidates($php, null, null);

        $keys = array_column($candidates, 0);
        self::assertNotContains('LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:tx_powermail_domain_model_field.autocomplete_token', $keys);
    }

    public function testUnknownClassConstantNotInIndexIsDropped(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Other { public const FOO = 'bar'; }");
        $php = "<?php \$x = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:' . Field::TABLE_NAME . '.field';";

        $candidates = $this->getCandidates($php, null, $index);

        $keys = array_column($candidates, 0);
        foreach ($keys as $key) {
            self::assertStringEndsNotWith('.field', $key);
        }
    }

    public function testResolvesExplicitStaticPropertyFromIndexInConcatenation(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class AddAutocompleteTokens { public static string \$LLL = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.'; }");
        $php = "<?php \$x = AddAutocompleteTokens::\$LLL . 'name';";

        $candidates = $this->getCandidates($php, null, $index);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.name', $keys);
    }

    public function testResolvesSelfStaticPropertyWithinDefiningClass(): void
    {
        $index = new ClassConstantIndex();
        $php = <<<'PHP'
<?php
class AddAutocompleteTokens {
    public static string $LLL = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.';
    public static function items(): array {
        return [
            ['label' => self::$LLL . 'name'],
            ['label' => self::$LLL . 'email'],
        ];
    }
}
PHP;
        $index->addSource($php);

        $candidates = $this->getCandidates($php, null, $index);

        $keys = array_column($candidates, 0);
        self::assertContains('LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.name', $keys);
        self::assertContains('LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.email', $keys);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function getCandidates(string $php, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): array
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $ast = $parser->parse($php) ?? [];
        $visitor = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        return iterator_to_array($visitor->getCandidates(), false);
    }
}
