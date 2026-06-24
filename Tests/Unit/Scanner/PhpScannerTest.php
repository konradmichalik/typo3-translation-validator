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
use KonradMichalik\Typo3TranslationValidator\Scanner\{AstTranslationExtractor, PhpScanner};
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * PhpScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScannerTest extends TestCase
{
    private string $extPath;
    private PhpScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-php-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Classes/Service', 0o775, true);
        $this->scanner = new PhpScanner(new AstTranslationExtractor(new ReferenceNormalizer()));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenClassesDirectoryIsMissing(): void
    {
        $bare = sys_get_temp_dir().'/translation-validator-php-bare-'.bin2hex(random_bytes(8));
        mkdir($bare, 0o775, true);

        try {
            self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $bare)));
        } finally {
            rmdir($bare);
        }
    }

    public function testCollectsLocalizationUtilityShortFormCalls(): void
    {
        $this->writePhpFile('Classes/Service/Demo.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Demo {
    public function run(): ?string {
        return LocalizationUtility::translate('greeting.hello', 'other_ext');
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:other_ext/Resources/Private/Language/locallang.xlf:greeting.hello'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testCollectsFullyQualifiedLocalizationUtilityCalls(): void
    {
        $this->writePhpFile('Classes/Service/FullyQualified.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class FullyQualified {
    public function run(): ?string {
        return \TYPO3\CMS\Extbase\Utility\LocalizationUtility::translate('error.required', 'my_ext');
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:error.required'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testCollectsSingleArgLllStringFromLocalizationUtility(): void
    {
        $this->writePhpFile('Classes/Service/SingleArg.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class SingleArg {
    public function run(): ?string {
        return LocalizationUtility::translate(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_orphans.xlf:referenced.php.greeting',
        );
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_orphans.xlf:referenced.php.greeting'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testCollectsLanguageServiceSlCalls(): void
    {
        $this->writePhpFile('Classes/Service/Backend.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class Backend {
    public function label(): string {
        return $GLOBALS['LANG']->sL('LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:module.title');
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:module.title'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testDoesNotEmitDuplicateOccurrencesForSlReferences(): void
    {
        // An sL('LLL:EXT:…') call is seen both by the translation-call extractor
        // and by the loose-literal pass. The same (key, file, line) must only be
        // reported once.
        $this->writePhpFile('Classes/Service/Backend.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class Backend {
    public function label(): string {
        return $GLOBALS['LANG']->sL('LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:module.title');
    }
}
PHP);

        self::assertCount(1, $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testSkipsSlCallsThatAreNotLllReferences(): void
    {
        $this->writePhpFile('Classes/Service/NonLll.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class NonLll {
    public function transform(string $s): string {
        // Not a translation lookup — sL() can also be used for plain text in some custom code paths.
        return $GLOBALS['LANG']->sL('plain.text.value');
    }
}
PHP);

        self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $this->extPath)));
    }

    public function testSkipsDynamicallyConstructedKeys(): void
    {
        $this->writePhpFile('Classes/Service/Dynamic.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Dynamic {
    public function run(string $code): ?string {
        $a = LocalizationUtility::translate('error.' . $code, 'my_ext');
        $b = LocalizationUtility::translate($code, 'my_ext');
        return $a ?? $b;
    }
}
PHP);

        self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $this->extPath)));
    }

    public function testIgnoresLllStringsInCommentsButCollectsLooseLiterals(): void
    {
        $this->writePhpFile('Classes/Service/CommentNoise.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * Reference in docblock: LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:in.docblock
 */
final class CommentNoise {
    public function run(): ?string {
        // LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:in.line_comment
        $loose = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:loose.string';
        return LocalizationUtility::translate('actual.call', 'my_ext');
    }
}
PHP);

        // Docblock and line-comment references must never appear (they are not
        // string-literal nodes), but loose `LLL:EXT:` string literals are real
        // references and are collected alongside explicit translate() calls.
        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:actual.call',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:loose.string',
            ],
            $keys,
        );
    }

    public function testCollectsLllConcatWithClassConstantInClassArrays(): void
    {
        // The flash-message idiom in controllers: a label built as
        // 'LLL:EXT:' . self::EXT_KEY . '/…:key' inside a plain array — not a
        // translate() call. The known extension key fills the constant slot.
        $this->writePhpFile('Classes/Controller/ProxyController.php', <<<'PHP'
<?php
namespace My\Ext\Controller;
final class ProxyController {
    public function flash(): array {
        return [
            'title' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_be.xlf:message.assignee.changed.success.title',
        ];
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:message.assignee.changed.success.title'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testResolvesStaticPropertyPrefixWithLiteralSuffix(): void
    {
        // The powermail AddAutocompleteTokens idiom: a static-property prefix
        // ending in a dot, concatenated with literal suffixes inside an array.
        $this->writePhpFile('Classes/Tca/AddAutocompleteTokens.php', <<<'PHP'
<?php
namespace My\Ext\Tca;
class AddAutocompleteTokens {
    public static string $LLL = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:autocomplete_token.';
    public static function items(): array {
        return [
            ['label' => self::$LLL . 'name', 'value' => 'name'],
            ['label' => self::$LLL . 'email', 'value' => 'email'],
        ];
    }
}
PHP);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:autocomplete_token.email',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:autocomplete_token.name',
            ],
            $keys,
        );
    }

    public function testHandlesUnparseablePhpFilesGracefully(): void
    {
        $this->writePhpFile('Classes/Service/Broken.php', '<?php this is not valid php');
        $this->writePhpFile('Classes/Service/Valid.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Valid {
    public function run(): ?string {
        return LocalizationUtility::translate('valid', 'my_ext');
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:valid'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testIgnoresCustomTranslationHelperCallsWhenNotConfigured(): void
    {
        // Without configuration, a private $this->translate('key') helper must
        // remain invisible to the scanner — backwards compatibility.
        $this->writePhpFile('Classes/Service/Helper.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class Helper {
    public function run(): string {
        return $this->translate('tooltip.enable', 'Enable');
    }
    private function translate(string $key, string $fallback): string { return $fallback; }
}
PHP);

        self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $this->extPath)));
    }

    public function testCollectsCustomTranslationHelperCallsWhenConfigured(): void
    {
        $this->writeConfig("orphans:\n  translationHelperMethods:\n    - translate\n");
        $this->writePhpFile('Classes/Service/Helper.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class Helper {
    public function run(): string {
        return $this->translate('tooltip.enable', 'Enable');
    }
    private function translate(string $key, string $fallback): string { return $fallback; }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:tooltip.enable'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testCollectsMultipleConfiguredHelperMethods(): void
    {
        $this->writeConfig("orphans:\n  translationHelperMethods:\n    - translate\n    - translateLabel\n");
        $this->writePhpFile('Classes/Service/Multi.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class Multi {
    public function run(): string {
        $a = $this->translate('one', 'fallback');
        $b = $this->translateLabel('two');
        return $a.$b;
    }
    private function translate(string $key, string $fallback): string { return $fallback; }
    private function translateLabel(string $key): string { return $key; }
}
PHP);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:one',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:two',
            ],
            $keys,
        );
    }

    public function testIgnoresStaticHelperCallsWhenNotConfigured(): void
    {
        $this->writePhpFile('Classes/Service/StaticHelper.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use My\Ext\Utility\TranslateUtility;
final class StaticHelper {
    public function run(): string {
        return TranslateUtility::getLll('widget.title');
    }
}
PHP);

        self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $this->extPath)));
    }

    public function testCollectsStaticHelperCallsWhenConfigured(): void
    {
        $this->writeConfig("orphans:\n  translationHelperMethods:\n    - getLll\n");
        $this->writePhpFile('Classes/Service/StaticHelper.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use My\Ext\Utility\TranslateUtility;
final class StaticHelper {
    public function run(): string {
        return TranslateUtility::getLll('widget.title');
    }
}
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widget.title'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testStaticAndInstanceHelpersResolveSideBySide(): void
    {
        $this->writeConfig("orphans:\n  translationHelperMethods:\n    - getLll\n    - translate\n");
        $this->writePhpFile('Classes/Service/Mixed.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use My\Ext\Utility\TranslateUtility;
final class Mixed {
    public function run(): string {
        $a = TranslateUtility::getLll('static.key');
        $b = $this->translate('instance.key', 'fallback');
        return $a.$b;
    }
    private function translate(string $key, string $fallback): string { return $fallback; }
}
PHP);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:instance.key',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:static.key',
            ],
            $keys,
        );
    }

    public function testSkipsDynamicKeysInCustomHelper(): void
    {
        $this->writeConfig("orphans:\n  translationHelperMethods:\n    - translate\n");
        $this->writePhpFile('Classes/Service/Dynamic.php', <<<'PHP'
<?php
namespace My\Ext\Service;
final class Dynamic {
    public function run(string $suffix): string {
        return $this->translate('prefix.' . $suffix, 'fallback');
    }
    private function translate(string $key, string $fallback): string { return $fallback; }
}
PHP);

        self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $this->extPath)));
    }

    public function testReportsFileAndLineFromAstNode(): void
    {
        $this->writePhpFile('Classes/Service/Located.php', <<<'PHP'
<?php
namespace My\Ext\Service;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Located {
    public function run(): ?string {
        return LocalizationUtility::translate('greeting', 'my_ext');
    }
}
PHP);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame('Classes/Service/Located.php', $occurrences[0]->file);
        self::assertSame(6, $occurrences[0]->line);
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     *
     * @return list<string>
     */
    private function keysOf(array $occurrences): array
    {
        return array_values(array_unique(array_map(static fn (ReferenceOccurrence $o) => $o->key, $occurrences)));
    }

    private function writeConfig(string $yaml): void
    {
        $configDir = $this->extPath.'/Configuration';
        if (!is_dir($configDir)) {
            mkdir($configDir, 0o775, true);
        }
        file_put_contents($configDir.'/TranslationValidator.yaml', $yaml);
    }

    private function writePhpFile(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/'.$relativePath;
        $dir = dirname($absolute);
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        file_put_contents($absolute, $content);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if (false === $items) {
            return;
        }

        foreach ($items as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }

            $full = $path.'/'.$item;
            if (is_dir($full)) {
                $this->removeDirectory($full);
            } else {
                unlink($full);
            }
        }

        rmdir($path);
    }
}
