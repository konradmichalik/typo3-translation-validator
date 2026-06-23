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

use KonradMichalik\Typo3TranslationValidator\Resolver\ReferenceNormalizer;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Scanner\PhpTranslationVisitor;
use PhpParser\{NodeTraverser, ParserFactory};
use PHPUnit\Framework\TestCase;

/**
 * PhpTranslationVisitorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpTranslationVisitorTest extends TestCase
{
    private ReferenceNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new ReferenceNormalizer();
    }

    /**
     * @param list<string> $helperMethods
     *
     * @return list<ReferenceOccurrence>
     */
    private function extractOccurrences(string $php, string $extensionKey = 'my_ext', array $helperMethods = []): array
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $ast = $parser->parse($php) ?? [];
        $visitor = new PhpTranslationVisitor($this->normalizer, $extensionKey, 'Classes/Demo.php', $helperMethods);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        return $visitor->getOccurrences();
    }

    public function testCollectsLocalizationUtilityStaticCall(): void
    {
        $php = <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Demo {
    public function run(): ?string {
        return LocalizationUtility::translate('greeting', 'my_ext');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $occurrences[0]->key);
        self::assertSame('Classes/Demo.php', $occurrences[0]->file);
    }

    public function testCollectsFullyQualifiedLocalizationUtilityCall(): void
    {
        $php = <<<'PHP'
<?php
final class Demo {
    public function run(): ?string {
        return \TYPO3\CMS\Extbase\Utility\LocalizationUtility::translate('label', 'other_ext');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:other_ext/Resources/Private/Language/locallang.xlf:label', $occurrences[0]->key);
    }

    public function testCollectsSlMethodWithLllPrefix(): void
    {
        $php = "<?php \$x->sL('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:some.key');";

        $occurrences = $this->extractOccurrences($php);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:some.key', $occurrences[0]->key);
    }

    public function testIgnoresSlMethodWithoutLllPrefix(): void
    {
        $php = "<?php \$x->sL('plain.key');";

        $occurrences = $this->extractOccurrences($php);

        self::assertSame([], $occurrences);
    }

    public function testCollectsInstanceHelperMethodCall(): void
    {
        $php = <<<'PHP'
<?php
final class Demo {
    public function run(): string {
        return $this->translate('helper.key');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php, 'my_ext', ['translate']);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:helper.key', $occurrences[0]->key);
    }

    public function testCollectsStaticHelperMethodCall(): void
    {
        $php = <<<'PHP'
<?php
final class Demo {
    public static function run(): string {
        return self::trans('static.key');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php, 'my_ext', ['trans']);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:static.key', $occurrences[0]->key);
    }

    public function testIgnoresHelperMethodNotInConfiguredList(): void
    {
        $php = "<?php \$x->customTranslate('some.key');";

        $occurrences = $this->extractOccurrences($php, 'my_ext', ['translate']);

        self::assertSame([], $occurrences);
    }

    public function testReturnsEmptyArrayWhenNoCallsMatch(): void
    {
        $php = "<?php return ['foo' => 'bar'];";

        $occurrences = $this->extractOccurrences($php);

        self::assertSame([], $occurrences);
    }

    public function testReportsCorrectLineNumber(): void
    {
        $php = <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Located {
    public function run(): ?string {
        return LocalizationUtility::translate('foo', 'my_ext');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php);

        self::assertCount(1, $occurrences);
        self::assertSame(5, $occurrences[0]->line);
    }

    public function testUsesCurrentExtensionKeyWhenNoExtNameGiven(): void
    {
        $php = <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Demo {
    public function run(): ?string {
        return LocalizationUtility::translate('implicit.key');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php, 'my_ext');

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:implicit.key', $occurrences[0]->key);
    }

    public function testCollectsMultipleOccurrences(): void
    {
        $php = <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Demo {
    public function run(): void {
        LocalizationUtility::translate('key.one', 'my_ext');
        LocalizationUtility::translate('key.two', 'my_ext');
        $x->sL('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key.three');
    }
}
PHP;

        $occurrences = $this->extractOccurrences($php);

        self::assertCount(3, $occurrences);
    }

}
