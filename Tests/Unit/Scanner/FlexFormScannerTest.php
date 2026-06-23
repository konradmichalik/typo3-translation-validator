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
use KonradMichalik\Typo3TranslationValidator\Scanner\FlexFormScanner;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * FlexFormScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FlexFormScannerTest extends TestCase
{
    private string $extPath;

    private FlexFormScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-flexform-'.bin2hex(random_bytes(8));
        mkdir($this->extPath, 0o775, true);
        $this->scanner = new FlexFormScanner();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenFlexFormDirectoryIsMissing(): void
    {
        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testExtractsLllReferencesFromFlexFormLabels(): void
    {
        $this->writeFile('Configuration/FlexForms/flexform_main.xml', <<<'XML'
            <T3DataStructure>
                <sheets>
                    <sDEF>
                        <ROOT>
                            <sheetTitle>LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:sheet.title</sheetTitle>
                            <el>
                                <settings.header>
                                    <label>LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.header</label>
                                </settings.header>
                            </el>
                        </ROOT>
                    </sDEF>
                </sheets>
            </T3DataStructure>
            XML);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:sheet.title', $keys);
        self::assertContains('LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.header', $keys);
    }

    public function testReportsRelativeFileAndLine(): void
    {
        $this->writeFile('Configuration/FlexForms/flexform_main.xml', "<root>\n<label>LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.header</label>\n</root>\n");

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame('Configuration/FlexForms/flexform_main.xml', $occurrences[0]->file);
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
