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

use KonradMichalik\Typo3TranslationValidator\Resolver\{DomainResolver, ReferenceNormalizer};
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Scanner\JsScanner;
use KonradMichalik\Typo3TranslationValidator\Service\{DefinedKeyCollector, ExtensionPathResolver};
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * JsScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class JsScannerTest extends TestCase
{
    private string $extPath;

    private JsScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-js-'.bin2hex(random_bytes(8));
        mkdir($this->extPath, 0o775, true);
        $this->scanner = new JsScanner(
            new ReferenceNormalizer(),
            new DomainResolver(new ExtensionPathResolver()),
            new DefinedKeyCollector(),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenPublicDirectoryIsMissing(): void
    {
        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testExtractsLllLiteralsFromJsAndJsonFiles(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', "const label = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save';\n");
        $this->writeFile('Resources/Public/Config/widget.json', '{"label": "LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widget.title"}');

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save', $keys);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widget.title', $keys);
    }

    public function testNormalisesTypo3LangBracketAccessToCurrentExtensionDefaultFile(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', "alert(TYPO3.lang['confirm.delete']);\n");

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:confirm.delete', $keys);
    }

    public function testNormalisesTypo3LangOptionalChainingAccessToCurrentExtensionDefaultFile(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', "const text = TYPO3.lang?.['button.modal.footer.close'] || 'Close';\n");

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:button.modal.footer.close', $keys);
    }

    public function testMarksTypo3LangAccessFollowedByOrNullishFallbackAsHavingDefault(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', <<<'JS'
const a = TYPO3.lang['btn.cancel'] || 'Cancel';
const b = TYPO3.lang?.['btn.save'] ?? 'Save';
const c = TYPO3.lang['btn.plain'];
JS);

        $byKey = [];
        foreach ($this->scanner->scan('my_ext', $this->extPath) as $occurrence) {
            $byKey[$occurrence->key] = $occurrence->hasDefault;
        }

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertTrue($byKey[$base.'btn.cancel'], '|| fallback should mark a default');
        self::assertTrue($byKey[$base.'btn.save'], '?? fallback should mark a default');
        self::assertFalse($byKey[$base.'btn.plain'], 'plain access has no default');
    }

    public function testReportsRelativeFileAndLineForLiterals(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', "// header\nconst label = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save';\n");

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertSame('Resources/Public/JavaScript/Module.js', $occurrences[0]->file);
        self::assertSame(2, $occurrences[0]->line);
    }

    public function testDetectsLllHelperAndPropertyAccess(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', <<<'JS'
import {lll} from '@typo3/core/lit-helper.js';
const a = lll('helper.key');
const b = TYPO3.lang.property_key;
const c = TYPO3.lang?.optional_key;
const d = TYPO3.lang.hasOwnProperty('x');
const g = TYPO3.lang.nested.property;
TYPO3.lang.assigned = 'x';
const h = TYPO3.lang.hasOwnProperty.call(TYPO3.lang, 'y');
const e = notlll('other.key');
const f = obj.lll('method.key');
JS);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertEqualsCanonicalizing([$base.'helper.key', $base.'property_key', $base.'optional_key'], $keys);
        self::assertCount(3, $keys);
    }

    public function testBareKeyAccessKeepsTheFallbackFlag(): void
    {
        $this->writeFile('Resources/Public/JavaScript/Module.js', "const a = TYPO3.lang.close || 'Close';\nconst b = lll('dotted.key');\n");

        $byKey = [];
        foreach ($this->scanner->scan('my_ext', $this->extPath) as $occurrence) {
            $byKey[$occurrence->key] = $occurrence->hasDefault;
        }

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertTrue($byKey[$base.'close']);
        self::assertFalse($byKey[$base.'dotted.key']);
    }

    public function testResolvesBareKeysAgainstEveryLabelFileThatDefinesThem(): void
    {
        $this->writeXliff('locallang_be.xlf', ['only.in.be', 'in.both']);
        $this->writeXliff('locallang_other.xlf', ['in.both']);
        $this->writeFile('Resources/Public/JavaScript/Module.js', "lll('only.in.be'); lll('in.both'); lll('defined.nowhere');\n");

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/';
        self::assertSame([
            $base.'locallang_be.xlf:only.in.be',
            $base.'locallang_be.xlf:in.both',
            $base.'locallang_other.xlf:in.both',
            $base.'locallang.xlf:defined.nowhere',
        ], $keys);
    }

    public function testResolvesMinifiedLabelsImportWithDollarBinding(): void
    {
        $this->writeXliff('Modules/news.xlf', ['title']);
        $this->writeFile('Resources/Public/JavaScript/module.min.js', 'import $l from"~labels/my_ext.modules.news";x($l.get("title"));');

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/Modules/news.xlf:title'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testResolvesLabelsImportThroughTheDomainMap(): void
    {
        $this->writeXliff('Modules/news.xlf', ['title']);
        $this->writeFile('Resources/Public/JavaScript/Module.js', <<<'JS'
import labels from '~labels/my_ext.modules.news';
const a = labels.get('title');
const b = other.get('not.a.label');
JS);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/Modules/news.xlf:title'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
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

    private function writeFile(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/'.$relativePath;
        $dir = dirname($absolute);
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        file_put_contents($absolute, $content);
    }

    /**
     * @param list<string> $keys
     */
    private function writeXliff(string $relativeToLanguageDir, array $keys): void
    {
        $body = '';
        foreach ($keys as $key) {
            $body .= "<trans-unit id=\"{$key}\"><source>{$key}</source></trans-unit>";
        }

        $this->writeFile('Resources/Private/Language/'.$relativeToLanguageDir, <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">
    <file source-language="en" datatype="plaintext" original="messages" date="2026-01-01T00:00:00Z" product-name="my_ext">
        <header/>
        <body>{$body}</body>
    </file>
</xliff>
XML);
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
