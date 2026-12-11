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

use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Scanner\TypoScriptScanner;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * TypoScriptScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TypoScriptScannerTest extends TestCase
{
    private string $extPath;

    private TypoScriptScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-typoscript-'.bin2hex(random_bytes(8));
        mkdir($this->extPath, 0o775, true);
        $this->scanner = new TypoScriptScanner();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenConfigurationDirectoryIsMissing(): void
    {
        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testExtractsLabelReferencesFromExtConfTemplate(): void
    {
        file_put_contents($this->extPath.'/ext_conf_template.txt', <<<'TXT'
# cat=records/enable/103; type=boolean; label=LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:extmng.prependAtCopy
prependAtCopy = 1

# cat=basic; type=string; label=Plain text label
other = x
TXT);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:extmng.prependAtCopy', $occurrences[0]->key);
        self::assertSame('ext_conf_template.txt', $occurrences[0]->file);
        self::assertSame(1, $occurrences[0]->line);
    }

    public function testExtractsReferencesFromTypoScriptAndTsConfigFiles(): void
    {
        $this->writeFile('Configuration/TypoScript/setup.typoscript', "plugin.tx_my {\n  view.templateLayouts.1 = LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default\n}\n");
        $this->writeFile('Configuration/TsConfig/Page/All.tsconfig', "mod.web_layout.BackendLayouts.foo.title = LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:layout.foo\n");

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default', $keys);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:layout.foo', $keys);
    }

    public function testIgnoresNonTypoScriptFilesInConfiguration(): void
    {
        $this->writeFile('Configuration/Services.yaml', "foo: LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:yaml.key\n");

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testReportsRelativeFileAndLine(): void
    {
        $this->writeFile('Configuration/TypoScript/setup.typoscript', "# header\nfoo = LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default\n");

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame('Configuration/TypoScript/setup.typoscript', $occurrences[0]->file);
        self::assertSame(2, $occurrences[0]->line);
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
