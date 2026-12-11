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

use KonradMichalik\Typo3TranslationValidator\Scanner\{ClassConstantIndex, LllConcatVisitor, LllStringExtractor};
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

    public function testCollectsDirectLiteralWithTcaDivMarkerPrefix(): void
    {
        // The pervasive TCA `showitem` idiom `'--div--;LLL:EXT:…:key, field1, field2'`
        // embeds the reference after a marker prefix instead of at the string start.
        $php = "<?php \$x = '--div--;LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:tabs.access, sys_language_uid';";

        $candidates = $this->getCandidates($php);

        $keys = array_column($candidates, 0);
        self::assertNotEmpty($candidates, 'Literal containing an LLL:EXT: reference after a non-LLL prefix must still be recorded as a candidate.');
        self::assertContains('--div--;LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:tabs.access, sys_language_uid', $keys);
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

        self::assertSame([], $candidates);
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

    public function testResolvesSelfAndStaticClassConstantsWithinDefiningClass(): void
    {
        $php = <<<'PHP'
<?php
class Renderer {
    private const LLPATH = 'LLL:EXT:news/Resources/Private/Language/locallang_be.xlf:';
    public function a() { return $this->sL(self::LLPATH . 'pagemodule.a'); }
    public function b() { return $this->sL(static::LLPATH . 'pagemodule.b'); }
}
PHP;
        $index = new ClassConstantIndex();
        $index->addSource($php);

        $keys = array_column($this->getCandidates($php, null, $index), 0);

        self::assertContains('LLL:EXT:news/Resources/Private/Language/locallang_be.xlf:pagemodule.a', $keys);
        self::assertContains('LLL:EXT:news/Resources/Private/Language/locallang_be.xlf:pagemodule.b', $keys);
    }

    public function testSelfConstantOutsideAClassStaysUnresolved(): void
    {
        $php = "<?php \$x = self::LLPATH . 'key';";
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Renderer { const LLPATH = 'LLL:EXT:a/b.xlf:'; }");

        self::assertSame([], $this->getCandidates($php, null, $index));
    }

    public function testParentConstantIsNotResolvedAgainstTheChildClass(): void
    {
        $php = <<<'PHP'
<?php
class A { const P = 'LLL:EXT:a/x.xlf:'; }
class B extends A {
    const P = 'LLL:EXT:b/y.xlf:';
    public function g() { return parent::P . 'k'; }
}
PHP;
        $index = new ClassConstantIndex();
        $index->addSource($php);

        $keys = array_column($this->getCandidates($php, null, $index), 0);
        self::assertNotContains('LLL:EXT:a/x.xlf:k', $keys);
        self::assertNotContains('LLL:EXT:b/y.xlf:k', $keys);
    }

    public function testSelfInsideAnAnonymousClassIsNotTheOuterClass(): void
    {
        $php = <<<'PHP'
<?php
class A {
    const P = 'LLL:EXT:a/x.xlf:';
    public function f() {
        return new class {
            public function g() { return self::P . 'k'; }
        };
    }
}
PHP;
        $index = new ClassConstantIndex();
        $index->addSource($php);

        $keys = array_column($this->getCandidates($php, null, $index), 0);
        self::assertNotContains('LLL:EXT:a/x.xlf:k', $keys);
        self::assertNotContains('LLL:EXT:b/y.xlf:k', $keys);
    }

    public function testSelfAfterAnAnonymousClassIsTheOuterClassAgain(): void
    {
        $php = <<<'PHP'
<?php
class A {
    const P = 'LLL:EXT:a/x.xlf:';
    public function f() {
        $o = new class {};
        return self::P . 'k';
    }
}
PHP;
        $index = new ClassConstantIndex();
        $index->addSource($php);

        self::assertContains('LLL:EXT:a/x.xlf:k', array_column($this->getCandidates($php, null, $index), 0));
    }

    public function testResolvesInstancePropertyDefaultThroughThis(): void
    {
        $php = <<<'PHP'
<?php
class Form {
    protected string $localLangPrefix = 'LLL:EXT:femanager/Resources/Private/Language/locallang.xlf:';
    public function label() { return $this->localLangPrefix . 'title'; }
}
PHP;
        $index = new ClassConstantIndex();
        $index->addSource($php);

        $keys = array_column($this->getCandidates($php, null, $index), 0);

        self::assertContains('LLL:EXT:femanager/Resources/Private/Language/locallang.xlf:title', $keys);
    }

    public function testReportsALongChainOnceInsteadOfPerNestedConcat(): void
    {
        // Only the outermost node of a `.` chain is a value that exists at
        // runtime. Resolving each nested spine node as well produced duplicate
        // and truncated findings, and made the pass cubic in the chain length.
        $php = <<<'PHP'
            <?php
            $label = 'LLL:EXT:my_ext/Resources/Private/Language/' . 'locallang' . '.xlf' . ':' . 'a' . '.b' . '.c';
            PHP;

        // Filtered as production does: the bare `LLL:EXT:…/Language/` operand is
        // a prefix, not a reference, and is dropped downstream.
        $keys = array_column(iterator_to_array(
            LllStringExtractor::filterLllCandidates($this->getCandidates($php)),
            false,
        ), 0);

        self::assertSame(['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a.b.c'], $keys);
    }

    public function testStillResolvesAChainNestedInsideAnotherExpression(): void
    {
        // This inner chain is reached through a call argument, not through the
        // outer chain's own left/right spine, so it must still be recorded.
        $php = <<<'PHP'
            <?php
            $x = 'prefix' . sprintf('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:' . 'nested');
            PHP;

        $keys = array_column($this->getCandidates($php), 0);

        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:nested', $keys);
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
