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
use KonradMichalik\Typo3TranslationValidator\Scanner\JsScanner;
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
        $this->scanner = new JsScanner(new ReferenceNormalizer());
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
