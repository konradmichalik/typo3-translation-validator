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
use KonradMichalik\Typo3TranslationValidator\Scanner\FluidScanner;
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionPathResolver;
use PHPUnit\Framework\TestCase;

use function dirname;
use function sprintf;

/**
 * FluidScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FluidScannerTest extends TestCase
{
    private string $extPath;
    private FluidScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-fluid-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Resources/Private/Templates', 0o775, true);
        $this->scanner = new FluidScanner(
            new ReferenceNormalizer(),
            new DomainResolver(new ExtensionPathResolver()),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenTemplateRootIsMissing(): void
    {
        $bare = sys_get_temp_dir().'/translation-validator-fluid-bare-'.bin2hex(random_bytes(8));
        mkdir($bare, 0o775, true);

        try {
            self::assertSame([], $this->keysOf($this->scanner->scan('my_ext', $bare)));
        } finally {
            rmdir($bare);
        }
    }

    public function testSkipsNodeModulesAndVendorDirectories(): void
    {
        $tag = '<f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:%s" />';
        $this->writeTemplate('Templates/Own.html', sprintf($tag, 'own'));
        $this->writeTemplate('Templates/node_modules/pkg/Third.html', sprintf($tag, 'node'));
        $this->writeTemplate('Templates/vendor/pkg/Third.html', sprintf($tag, 'vendor'));

        self::assertSame(['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:own'], $this->keysOf($this->scanner->scan('my_ext', $this->extPath)));
    }

    public function testCollectsFullLllReferencesFromAttributeAndInlineSyntax(): void
    {
        $this->writeTemplate('Templates/Demo.html', <<<'HTML'
<h1><f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title" /></h1>
<p>{f:translate(key: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.subtitle')}</p>
HTML);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.subtitle',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title',
            ],
            $keys,
        );
    }

    public function testImplicitModeResolvesAgainstScannedExtension(): void
    {
        $this->writeTemplate('Templates/Implicit.html', <<<'HTML'
<f:translate key="button.submit" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:button.submit'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testMarksReferencesCarryingADefaultArgument(): void
    {
        $this->writeTemplate('Templates/Defaults.html', <<<'HTML'
<f:translate key="with.attr.default" default="Fallback" />
<p>{f:translate(key: 'with.inline.empty.default', default: '')}</p>
<p>{f:translate(key: 'without.default')}</p>
HTML);

        $byKey = [];
        foreach ($this->scanner->scan('my_ext', $this->extPath) as $occurrence) {
            $byKey[$occurrence->key] = $occurrence->hasDefault;
        }

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertTrue($byKey[$base.'with.attr.default']);
        self::assertTrue($byKey[$base.'with.inline.empty.default']);
        self::assertFalse($byKey[$base.'without.default']);
    }

    public function testTagContentCountsAsDefault(): void
    {
        $this->writeTemplate('Templates/Content.html', <<<'HTML'
<f:translate key="with.content">List</f:translate>
<f:translate key="with.nested.markup"><b>List</b></f:translate>
<f:translate key="blank.content">
</f:translate>
<f:translate key="self.closing" />
<f:translate key="no.content"></f:translate>
HTML);

        $byKey = [];
        foreach ($this->scanner->scan('my_ext', $this->extPath) as $occurrence) {
            $byKey[$occurrence->key] = $occurrence->hasDefault;
        }

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertTrue($byKey[$base.'with.content']);
        self::assertTrue($byKey[$base.'with.nested.markup']);
        self::assertFalse($byKey[$base.'blank.content']);
        self::assertFalse($byKey[$base.'self.closing']);
        self::assertFalse($byKey[$base.'no.content']);
    }

    public function testFlagsTranslateViewHelpersOfOtherNamespaces(): void
    {
        $this->writeTemplate('Templates/Foreign.html', <<<'HTML'
<f:translate key="core.one" />
<p>{f:translate(key: 'core.inline')}</p>
<p>{freeCap:translate(key: 'foreign.inline')}</p>
<my:translate key="foreign.tag" />
HTML);

        $byKey = [];
        foreach ($this->scanner->scan('my_ext', $this->extPath) as $occurrence) {
            $byKey[$occurrence->key] = $occurrence->foreignViewHelper;
        }

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertFalse($byKey[$base.'core.one']);
        self::assertFalse($byKey[$base.'core.inline']);
        self::assertTrue($byKey[$base.'foreign.inline']);
        self::assertTrue($byKey[$base.'foreign.tag']);
    }

    public function testAliasedCoreNamespaceIsNotForeign(): void
    {
        $this->writeTemplate('Templates/Alias.html', <<<'HTML'
<html xmlns:core="http://typo3.org/ns/TYPO3/CMS/Fluid/ViewHelpers" data-namespace-typo3-fluid="true">
<core:translate key="aliased.xmlns" />
{namespace viewhelper=TYPO3\CMS\Fluid\ViewHelpers}
<viewhelper:translate key="aliased.directive">List</viewhelper:translate >
</html>
HTML);

        $byKey = [];
        foreach ($this->scanner->scan('my_ext', $this->extPath) as $occurrence) {
            $byKey[$occurrence->key] = [$occurrence->foreignViewHelper, $occurrence->hasDefault];
        }

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
        self::assertSame([false, false], $byKey[$base.'aliased.xmlns']);
        self::assertSame([false, true], $byKey[$base.'aliased.directive']);
    }

    public function testExtensionNameAttributeOverridesAndIsConvertedToSnakeCase(): void
    {
        $this->writeTemplate('Templates/External.html', <<<'HTML'
<f:translate key="error.required" extensionName="OtherExtension" />
HTML);

        self::assertSame(
            ['LLL:EXT:other_extension/Resources/Private/Language/locallang.xlf:error.required'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testIdAttributeIsTreatedAsAliasForKey(): void
    {
        $this->writeTemplate('Templates/IdAlias.html', <<<'HTML'
<f:translate id="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:via.id" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:via.id'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testVariableKeysAreSkipped(): void
    {
        $this->writeTemplate('Templates/Dynamic.html', <<<'HTML'
<f:translate key="{dynamicKey}" />
<f:translate key="prefix.{type}" />
HTML);

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testCommentsAndCdataAreStripped(): void
    {
        $this->writeTemplate('Templates/Commented.html', <<<'HTML'
<f:comment>
    <f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:inside.fluid_comment" />
</f:comment>
<!--
    <f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:inside.html_comment" />
-->
<![CDATA[
    <f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:inside.cdata" />
]]>
<f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testCustomNamespacePrefixIsRecognised(): void
    {
        $this->writeTemplate('Templates/Custom.html', <<<'HTML'
<my:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:custom.ns" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:custom.ns'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testV14DomainAttributeResolvesToTheLabelFileOfTheDomain(): void
    {
        $this->writeLanguageFile('locallang_messages.xlf');
        $this->writeTemplate('Templates/Domain.html', <<<'HTML'
<f:translate domain="my_ext.messages" key="greeting" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_messages.xlf:greeting'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testV14DomainShortFormInKeyAlsoResolves(): void
    {
        $this->writeLanguageFile('locallang_messages.xlf');
        $this->writeTemplate('Templates/DomainShort.html', <<<'HTML'
<f:translate key="my_ext.messages:hello" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_messages.xlf:hello'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testV14DomainInlineFormAlsoResolves(): void
    {
        $this->writeLanguageFile('locallang_toolbar.xlf');
        $this->writeTemplate('Templates/DomainInline.html', <<<'HTML'
<p>{f:translate(domain: 'my_ext.toolbar', key: 'save')}</p>
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_toolbar.xlf:save'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testV14DomainShortFormResolvesUpperCamelCaseFileNames(): void
    {
        $this->writeLanguageFile('Database.xlf');
        $this->writeTemplate('Templates/DomainCamelCase.html', <<<'HTML'
<f:translate key="my_ext.database:formManager.headline" />
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/Database.xlf:formManager.headline'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testV14DomainWithSubdirectorySegmentsInAttributeAndShortForm(): void
    {
        $this->writeLanguageFile('Modules/overview.xlf');
        $this->writeTemplate('Templates/DomainSegments.html', <<<'HTML'
<f:translate domain="fx.modules.overview" key="title" />
<f:translate key="fx.modules.overview:subtitle" />
HTML);

        self::assertSame(
            [
                'LLL:EXT:fx/Resources/Private/Language/Modules/overview.xlf:title',
                'LLL:EXT:fx/Resources/Private/Language/Modules/overview.xlf:subtitle',
            ],
            $this->keysOf($this->scanner->scan('fx', $this->extPath)),
        );
    }

    public function testInlineSyntaxWithEscapedSingleQuotesIsResolved(): void
    {
        // Real-world calendarize pattern: `f:translate` nested inside a
        // single-quoted Fluid string, requiring `\'…\'` escapes.
        $this->writeTemplate('Partials/Date/Static.html', <<<'HTML'
{index.startDate -> f:format.date(format: '{f:translate(key: \'dateFormat\')}')}
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dateFormat'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testInlineSyntaxWithEscapedDoubleQuotesIsResolved(): void
    {
        // Mirror case: f:translate nested inside a double-quoted outer string
        // where the key uses escaped double quotes.
        $this->writeTemplate('Partials/Demo.html', <<<'HTML'
{index.title -> f:format.crop(append: "{f:translate(key: \"truncate.suffix\")}")}
HTML);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:truncate.suffix'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testReportsCorrectFileAndLineForEachOccurrence(): void
    {
        $this->writeTemplate('Templates/Located.html', "<h1>\n    <f:translate key=\"welcome.title\" />\n</h1>\n<p>\n    {f:translate(key: 'welcome.subtitle')}\n</p>\n");

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(2, $occurrences);
        self::assertSame('Resources/Private/Templates/Located.html', $occurrences[0]->file);
        self::assertSame(2, $occurrences[0]->line);
        self::assertSame('Resources/Private/Templates/Located.html', $occurrences[1]->file);
        self::assertSame(5, $occurrences[1]->line);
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

    private function writeLanguageFile(string $relativePath): void
    {
        $absolute = $this->extPath.'/Resources/Private/Language/'.$relativePath;
        if (!is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0o775, true);
        }
        touch($absolute);
    }

    private function writeTemplate(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/Resources/Private/'.$relativePath;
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
