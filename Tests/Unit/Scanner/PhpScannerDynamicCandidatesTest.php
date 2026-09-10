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
use KonradMichalik\Typo3TranslationValidator\Scanner\{AstTranslationExtractor, DynamicCandidateProviderInterface, PhpScanner};
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * PhpScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScannerDynamicCandidatesTest extends TestCase
{
    private string $extPath;
    private PhpScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-php-dyn-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Classes/Utility', 0o775, true);
        $this->scanner = new PhpScanner(new AstTranslationExtractor(new ReferenceNormalizer()));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testImplementsDynamicCandidateProviderInterface(): void
    {
        self::assertInstanceOf(DynamicCandidateProviderInterface::class, $this->scanner);
    }

    public function testReportsDynamicPrefixForDanglingConcatenation(): void
    {
        $this->writePhpFile('Classes/Utility/DiffUtility.php', <<<'PHP'
<?php
namespace My\Ext\Utility;
final class DiffUtility {
    public function label(string $actiontype): string {
        $ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.';
        return $ll . $actiontype;
    }
}
PHP);

        $candidates = $this->scanner->scanDynamicCandidates('my_ext', $this->extPath);

        self::assertCount(1, $candidates);
        self::assertSame('history.record.', $candidates[0]->staticPrefix);
        self::assertSame('Classes/Utility/DiffUtility.php', $candidates[0]->file);
    }

    public function testReturnsEmptyListWhenNothingIsDynamic(): void
    {
        $this->writePhpFile('Classes/Utility/Plain.php', <<<'PHP'
<?php
return ['x' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real_key'];
PHP);

        self::assertSame([], $this->scanner->scanDynamicCandidates('my_ext', $this->extPath));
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
