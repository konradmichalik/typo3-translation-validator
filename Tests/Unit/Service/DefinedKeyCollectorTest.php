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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Service;

use KonradMichalik\Typo3TranslationValidator\Service\DefinedKeyCollector;
use PHPUnit\Framework\TestCase;

use function sprintf;

/**
 * DefinedKeyCollectorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DefinedKeyCollectorTest extends TestCase
{
    private string $extPath;
    private DefinedKeyCollector $collector;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-collector-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Resources/Private/Language', 0o775, true);
        $this->collector = new DefinedKeyCollector();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenLanguageDirectoryMissing(): void
    {
        $bare = sys_get_temp_dir().'/translation-validator-bare-'.bin2hex(random_bytes(8));
        mkdir($bare, 0o775, true);

        try {
            self::assertSame([], $this->collector->collect('my_ext', $bare));
        } finally {
            rmdir($bare);
        }
    }

    public function testCollectsKeysFromSourceXliffWithFullLllPaths(): void
    {
        $this->writeXliff('locallang.xlf', ['welcome.title', 'welcome.subtitle']);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.title',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome.subtitle',
            ],
            $this->collector->collect('my_ext', $this->extPath),
        );
    }

    public function testSkipsTranslationVariants(): void
    {
        $this->writeXliff('locallang.xlf', ['key.a']);
        $this->writeXliff('de.locallang.xlf', ['key.a'], targetLanguage: 'de');
        $this->writeXliff('fr.locallang.xlf', ['key.a'], targetLanguage: 'fr');

        $keys = $this->collector->collect('my_ext', $this->extPath);

        self::assertCount(1, $keys);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key.a', $keys[0]);
    }

    public function testSkipsBcp47LanguageTagVariants(): void
    {
        $this->writeXliff('locallang.xlf', ['shared.key']);
        // Region-tagged translations per TYPO3 XLIFF format reference
        $this->writeXliff('de-CH.locallang.xlf', ['shared.key'], targetLanguage: 'de-CH');
        $this->writeXliff('pt-br.locallang.xlf', ['shared.key'], targetLanguage: 'pt-BR');
        // Script-tagged translation
        $this->writeXliff('zh-Hant.locallang.xlf', ['shared.key'], targetLanguage: 'zh-Hant');
        // Three-letter ISO 639-3 language code
        $this->writeXliff('eng.locallang.xlf', ['shared.key'], targetLanguage: 'eng');

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared.key'],
            $this->collector->collect('my_ext', $this->extPath),
        );
    }

    public function testDoesNotMisclassifySourceFilesWithUnderscores(): void
    {
        // `locallang_db.xlf` etc. start with a longer prefix and must NOT be
        // mistaken for a translation variant.
        $this->writeXliff('locallang_db.xlf', ['tca.key']);
        $this->writeXliff('locallang_csh_pages.xlf', ['csh.key']);

        $keys = $this->collector->collect('my_ext', $this->extPath);
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_csh_pages.xlf:csh.key',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tca.key',
            ],
            $keys,
        );
    }

    public function testDoesNotMisclassifyShortSourceFilenamesAsTranslations(): void
    {
        // Under the `direct` domain naming scheme a domain like `my_ext.db`
        // resolves to db.xlf. Skipping those as "German"/"Belarusian"
        // translations would drop every key they define, turning each of their
        // references into a phantom missing reference.
        $this->writeXliff('db.xlf', ['tca.title']);
        $this->writeXliff('be.xlf', ['module.title']);
        $this->writeXliff('de.db.xlf', ['tca.title'], targetLanguage: 'de');

        $keys = $this->collector->collect('my_ext', $this->extPath);
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/be.xlf:module.title',
                'LLL:EXT:my_ext/Resources/Private/Language/db.xlf:tca.title',
            ],
            $keys,
        );
    }

    public function testAggregatesMultipleSourceFiles(): void
    {
        $this->writeXliff('locallang.xlf', ['root.key']);
        $this->writeXliff('locallang_db.xlf', ['tca.label']);

        $keys = $this->collector->collect('my_ext', $this->extPath);
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:root.key',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tca.label',
            ],
            $keys,
        );
    }

    public function testCollectsKeysFromXliff20SourceFile(): void
    {
        // TYPO3 v14+ recommended format: <unit id="…"><segment><source>…</source></segment></unit>
        // instead of v1.2's <trans-unit id="…"><source>…</source></trans-unit>.
        $this->writeXliff20('locallang.xlf', ['v2.welcome.title', 'v2.button.save']);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:v2.welcome.title',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:v2.button.save',
            ],
            $this->collector->collect('my_ext', $this->extPath),
        );
    }

    public function testSkipsXliff20TargetLanguageVariant(): void
    {
        // trgLang="de" must classify the file as a translation variant, just
        // like target-language="de" does for v1.2.
        $this->writeXliff20('locallang.xlf', ['shared.key']);
        $this->writeXliff20('de.locallang.xlf', ['shared.key'], targetLanguage: 'de');

        $keys = $this->collector->collect('my_ext', $this->extPath);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared.key'],
            $keys,
        );
    }

    public function testCollectsKeysFromSiteSetLabels(): void
    {
        $this->writeXliff('labels.xlf', ['settings.title']);
        $this->moveIntoSet('labels.xlf', 'MySet');

        self::assertSame(
            ['LLL:EXT:my_ext/Configuration/Sets/MySet/labels.xlf:settings.title'],
            $this->collector->collect('my_ext', $this->extPath),
        );
    }

    public function testOnlyCollectsLabelsXlfFromTheSetsDirectory(): void
    {
        $this->writeXliff('other.xlf', ['a']);
        $this->moveIntoSet('other.xlf', 'MySet');
        $this->writeXliff('de.labels.xlf', ['b'], 'de');
        $this->moveIntoSet('de.labels.xlf', 'MySet');

        self::assertSame([], $this->collector->collect('my_ext', $this->extPath));
    }

    public function testIgnoresLabelsXlfNestedDeeperInTheSetsDirectory(): void
    {
        $this->writeXliff('labels.xlf', ['a']);
        $this->moveIntoSet('labels.xlf', 'MySet/Nested');

        self::assertSame([], $this->collector->collect('my_ext', $this->extPath));
    }

    public function testCollectsKeysFromXliffFilesInSubdirectories(): void
    {
        // Extensions such as friendsoftypo3/tt-address organise language files
        // into `db/` and `ff/` subfolders under `Resources/Private/Language/`.
        // TYPO3's `LLL:EXT:` resolution is path-based and handles this fine —
        // the collector must not silently drop these files.
        mkdir($this->extPath.'/Resources/Private/Language/db', 0o775, true);
        $this->writeXliff('db/locallang.xlf', ['extbase_title']);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/db/locallang.xlf:extbase_title'],
            $this->collector->collect('my_ext', $this->extPath),
        );
    }

    public function testAggregatesXliff12AndXliff20SourceFiles(): void
    {
        $this->writeXliff('locallang.xlf', ['legacy.key']);
        $this->writeXliff20('locallang_v2.xlf', ['modern.key']);

        $keys = $this->collector->collect('my_ext', $this->extPath);
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:legacy.key',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_v2.xlf:modern.key',
            ],
            $keys,
        );
    }

    /**
     * @param list<string> $keys
     */
    private function writeXliff20(string $filename, array $keys, ?string $targetLanguage = null): void
    {
        $trgLangAttr = null !== $targetLanguage ? sprintf(' trgLang="%s"', $targetLanguage) : '';
        $units = '';
        foreach ($keys as $key) {
            $target = null !== $targetLanguage ? "<target>{$key}</target>" : '';
            $units .= "<unit id=\"{$key}\"><segment><source>{$key}</source>{$target}</segment></unit>";
        }

        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<xliff version="2.0" xmlns="urn:oasis:names:tc:xliff:document:2.0" srcLang="en"{$trgLangAttr}>
    <file id="messages">{$units}</file>
</xliff>
XML;

        file_put_contents($this->extPath.'/Resources/Private/Language/'.$filename, $xml);
    }

    private function moveIntoSet(string $filename, string $setName): void
    {
        $setDir = $this->extPath.'/Configuration/Sets/'.$setName;
        if (!is_dir($setDir)) {
            mkdir($setDir, 0o775, true);
        }
        rename($this->extPath.'/Resources/Private/Language/'.$filename, $setDir.'/'.$filename);
    }

    /**
     * @param list<string> $keys
     */
    private function writeXliff(string $filename, array $keys, ?string $targetLanguage = null): void
    {
        $targetAttr = null !== $targetLanguage ? sprintf(' target-language="%s"', $targetLanguage) : '';
        $body = '';
        foreach ($keys as $key) {
            $body .= "<trans-unit id=\"{$key}\"><source>{$key}</source>".(null !== $targetLanguage ? "<target>{$key}</target>" : '').'</trans-unit>';
        }

        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">
    <file source-language="en"{$targetAttr} datatype="plaintext" original="messages" date="2026-01-01T00:00:00Z" product-name="my_ext">
        <header/>
        <body>{$body}</body>
    </file>
</xliff>
XML;

        file_put_contents($this->extPath.'/Resources/Private/Language/'.$filename, $xml);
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
